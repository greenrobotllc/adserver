<?php

namespace Tests\Feature;

use App\Jobs\SendRewardCallback;
use App\Models\RewardedDailyStat;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use App\Services\Rewarded\RewardedStats;
use App\Services\Rewarded\RewardSigner;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RewardedApiTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = '4b4f6e0c-8c55-4a3c-9a43-6a1b2c3d4e5f';

    private function adUrl(RewardedZone $zone, array $query = []): string
    {
        return "/api/v1/rewarded/{$zone->public_key}/ad?".http_build_query($query + ['device_id' => self::DEVICE, 'platform' => 'macos']);
    }

    /** Path of a URL the API handed out (start/complete/click). */
    private function path(string $url): string
    {
        return parse_url($url, PHP_URL_PATH);
    }

    private function connectNetwork(): void
    {
        app(Settings::class)->put(Settings::ADNETWORK_CONNECTION, ['url' => 'https://network.test', 'api_key' => str_repeat('k', 40)]);
    }

    private function networkAd(): array
    {
        return [
            'id' => 'imp_net1', 'format' => 'video', 'media_url' => 'https://network.test/storage/creatives/a.mp4',
            'duration_seconds' => 30, 'min_view_seconds' => 15, 'headline' => 'Net ad',
            'click_url' => 'https://network.test/api/v1/rewarded/i/t/click',
            'start_url' => 'https://network.test/api/v1/rewarded/i/t/start',
            'complete_url' => 'https://network.test/api/v1/rewarded/i/t/complete',
            'reward' => ['type' => 'coins', 'amount' => 50], 'expires_at' => '2099-01-01T00:00:00Z',
        ];
    }

    #[Test]
    public function unknown_or_disabled_zones_are_404_and_bad_params_422(): void
    {
        $this->getJson('/api/v1/rewarded/rz_doesnotexist1/ad?device_id='.self::DEVICE.'&platform=macos')->assertNotFound();
        $off = RewardedZone::factory()->create(['enabled' => false]);
        $this->getJson($this->adUrl($off))->assertNotFound();

        $zone = RewardedZone::factory()->create();
        $this->getJson($this->adUrl($zone, ['device_id' => 'not-a-uuid']))->assertUnprocessable();
        $this->getJson($this->adUrl($zone, ['platform' => 'toaster']))->assertUnprocessable();
    }

    #[Test]
    public function a_zone_without_sources_answers_no_fill_and_counts_the_request(): void
    {
        $zone = RewardedZone::factory()->create();

        $this->get($this->adUrl($zone))->assertNoContent()->assertHeader('Access-Control-Allow-Origin', '*');
        $this->assertSame(1, RewardedDailyStat::query()->where('rewarded_source_id', 0)->value('requests'));
    }

    #[Test]
    public function house_ad_full_flow_start_complete_receipt_click(): void
    {
        Queue::fake();
        $zone = RewardedZone::factory()->create(['callback_url' => 'https://game.example.com/cb']);
        RewardedSource::factory()->for($zone, 'zone')->create();

        $res = $this->getJson($this->adUrl($zone, ['user_id' => 'p7', 'custom_data' => 'lvl=3']))->assertOk();
        $this->assertEmpty($res->headers->getCookies());
        $ad = $res->json('ad');
        $this->assertSame('server', $res->json('source'));
        $this->assertSame(15, $ad['min_view_seconds']);
        $this->assertSame(['type' => 'coins', 'amount' => 50], $ad['reward']);
        $this->assertStringStartsWith(config('app.url'), $ad['complete_url']);

        $complete = $this->path($ad['complete_url']);
        $body = ['device_id' => self::DEVICE, 'watched_seconds' => 16];

        // Not started yet, then started but too soon.
        $this->postJson($complete, $body)->assertStatus(409)->assertJson(['reason' => 'not_started']);
        $this->postJson($this->path($ad['start_url']), ['device_id' => self::DEVICE])->assertNoContent();
        $this->postJson($complete, $body)->assertStatus(409)->assertJson(['reason' => 'too_soon']);

        // Someone else's device.
        $this->travel(20)->seconds();
        $this->postJson($complete, ['device_id' => '11111111-2222-4333-8444-555555555555'])->assertStatus(409)->assertJson(['reason' => 'device_mismatch']);

        $ok = $this->postJson($complete, $body)->assertOk()->assertJson(['rewarded' => true, 'reward' => ['amount' => 50]]);
        $payload = RewardSigner::verifyReceipt($ok->json('receipt'), $zone->fresh()->secret);
        $this->assertSame('p7', $payload['user_id']);
        $this->assertSame($ok->json('transaction_id'), $payload['txn']);

        // Single use.
        $this->postJson($complete, $body)->assertStatus(409)->assertJson(['reason' => 'already_completed']);

        // Signed server-side callback queued.
        Queue::assertPushed(SendRewardCallback::class, function (SendRewardCallback $job) use ($zone, $ok) {
            $query = parse_url($job->url, PHP_URL_QUERY);
            parse_str($query, $q);

            return str_starts_with($job->url, 'https://game.example.com/cb?')
                && $q['transaction_id'] === $ok->json('transaction_id')
                && $q['user_id'] === 'p7' && $q['custom_data'] === 'lvl=3'
                && RewardSigner::verifyCallbackQuery($query, $zone->fresh()->secret)
                && ! RewardSigner::verifyCallbackQuery($query, 'wrong-secret');
        });

        // Click goes only to the stored landing page, counted once.
        $this->get($this->path($ad['click_url']).'?url=https://evil.example')->assertRedirect('https://apps.apple.com/app/id123');
        $this->get($this->path($ad['click_url']))->assertRedirect('https://apps.apple.com/app/id123');

        $stat = RewardedDailyStat::query()->where('rewarded_source_id', '>', 0)->first();
        $this->assertSame([1, 1, 1, 1, 1], [$stat->requests, $stat->fills, $stat->starts, $stat->completions, $stat->clicks]);
    }

    #[Test]
    public function daily_cap_per_device_is_enforced(): void
    {
        $zone = RewardedZone::factory()->create(['rewards_per_device_per_day' => 1]);
        RewardedSource::factory()->for($zone, 'zone')->create(['min_view_seconds' => 0]);

        $results = [];
        foreach ([1, 2] as $i) {
            $ad = $this->getJson($this->adUrl($zone))->json('ad');
            $this->postJson($this->path($ad['start_url']), ['device_id' => self::DEVICE]);
            $results[] = $this->postJson($this->path($ad['complete_url']), ['device_id' => self::DEVICE])->json();
        }

        $this->assertTrue($results[0]['rewarded']);
        $this->assertSame(['rewarded' => false, 'reason' => 'daily_cap'], $results[1]);
    }

    #[Test]
    public function expired_and_forged_tokens_are_refused(): void
    {
        $zone = RewardedZone::factory()->create();
        RewardedSource::factory()->for($zone, 'zone')->create(['min_view_seconds' => 0]);
        $ad = $this->getJson($this->adUrl($zone))->json('ad');

        $this->postJson('/api/v1/rewarded/i/'.str_repeat('A', 43).'/complete', ['device_id' => self::DEVICE])->assertNotFound();
        $this->postJson('/api/v1/rewarded/i/short/start', ['device_id' => self::DEVICE])->assertNotFound();

        $this->travel(2)->hours();
        $this->postJson($this->path($ad['start_url']), ['device_id' => self::DEVICE])->assertStatus(409);
    }

    #[Test]
    public function liberty_network_fills_first_and_gets_viewer_context(): void
    {
        $this->connectNetwork();
        Http::fake(['network.test/api/v1/mediation/rewarded/*' => Http::response(['source' => 'server', 'ad' => $this->networkAd()])]);
        $zone = RewardedZone::factory()->create();
        RewardedSource::factory()->for($zone, 'zone')->liberty('ru_abcdefgh12')->create();
        RewardedSource::factory()->for($zone, 'zone')->create();

        $res = $this->getJson($this->adUrl($zone, ['user_id' => 'p7']), ['User-Agent' => 'MacGame/1'])->assertOk();

        $this->assertSame('imp_net1', $res->json('ad.id'));
        $this->assertSame('https://network.test/api/v1/rewarded/i/t/complete', $res->json('ad.complete_url'));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://network.test/api/v1/mediation/rewarded/ru_abcdefgh12/ad'
            && $r->method() === 'POST'
            && $r->hasHeader('Authorization', 'Bearer '.str_repeat('k', 40))
            && $r['device_id'] === self::DEVICE && $r['platform'] === 'macos' && $r['user_id'] === 'p7'
            && $r['client_ip'] === '127.0.0.1' && $r['user_agent'] === 'MacGame/1');
    }

    #[Test]
    public function falls_through_to_house_ads_when_the_network_has_nothing_or_fails(): void
    {
        $this->connectNetwork();
        $zone = RewardedZone::factory()->create();
        RewardedSource::factory()->for($zone, 'zone')->liberty()->create();
        RewardedSource::factory()->for($zone, 'zone')->create(['headline' => 'House']);

        foreach ([
            Http::response(null, 204),
            Http::response(['source' => 'server', 'ad' => ['media_url' => 'http://evil.com/x.mp4'] + $this->networkAd()]),
            Http::response('oops', 500),
            fn () => throw new ConnectionException('timed out'),
        ] as $networkAnswer) {
            Http::fake(['network.test/*' => $networkAnswer]);
            $this->getJson($this->adUrl($zone))->assertOk()->assertJsonPath('ad.headline', 'House');
        }
    }

    #[Test]
    public function client_sdk_networks_are_only_offered_to_mobile_apps_that_run_them(): void
    {
        $zone = RewardedZone::factory()->create();
        $client = RewardedSource::factory()->for($zone, 'zone')->client('admob')->create();
        RewardedSource::factory()->for($zone, 'zone')->create(['headline' => 'House']);

        // Mac: never a client instruction.
        $this->getJson($this->adUrl($zone, ['networks' => 'admob']))->assertJsonPath('source', 'server');
        // iOS without the SDK: house ad.
        $this->getJson($this->adUrl($zone, ['platform' => 'ios']))->assertJsonPath('ad.headline', 'House');

        $res = $this->getJson($this->adUrl($zone, ['platform' => 'ios', 'networks' => 'admob']))
            ->assertJson(['source' => 'client', 'network' => 'admob', 'unit_id' => 'ca-app-pub-1/2']);
        parse_str(parse_url($res->json('fallback_url'), PHP_URL_QUERY), $q);
        $this->assertSame((string) $client->id, $q['skip']);

        // The fallback skips the client source.
        $this->getJson(parse_url($res->json('fallback_url'), PHP_URL_PATH).'?'.http_build_query($q))
            ->assertJsonPath('ad.headline', 'House');
    }

    #[Test]
    public function waterfall_respects_priority_and_auto_orders_by_ecpm(): void
    {
        $zone = RewardedZone::factory()->create();
        RewardedSource::factory()->for($zone, 'zone')->create(['priority' => 50, 'headline' => 'Second']);
        $first = RewardedSource::factory()->for($zone, 'zone')->create(['priority' => 1, 'headline' => 'First']);
        RewardedSource::factory()->for($zone, 'zone')->create(['priority' => 0, 'headline' => 'Off', 'enabled' => false]);

        $this->getJson($this->adUrl($zone))->assertJsonPath('ad.headline', 'First');

        // Auto order: the source with the better measured eCPM wins despite priority.
        $zone->update(['auto_order' => true]);
        $second = $zone->sources()->where('headline', 'Second')->first();
        RewardedDailyStat::query()->create(['date' => now('UTC')->toDateString(), 'rewarded_zone_id' => $zone->id,
            'rewarded_source_id' => $second->id, 'fills' => 1000, 'revenue_micros' => 20_000_000]);
        RewardedDailyStat::query()->create(['date' => now('UTC')->subDay()->toDateString(), 'rewarded_zone_id' => $zone->id,
            'rewarded_source_id' => $first->id, 'fills' => 1000, 'revenue_micros' => 1_000_000]);

        $this->getJson($this->adUrl($zone))->assertJsonPath('ad.headline', 'Second');
    }

    #[Test]
    public function exchange_fills_are_counted_apart_and_left_out_of_ecpm(): void
    {
        $this->connectNetwork();
        Http::fake(['network.test/api/v1/mediation/rewarded/*' => Http::response(['source' => 'server', 'ad' => $this->networkAd() + ['exchange' => true]])]);
        $zone = RewardedZone::factory()->create();
        $source = RewardedSource::factory()->for($zone, 'zone')->liberty('ru_abcdefgh12')->create();

        $this->getJson($this->adUrl($zone))->assertOk()->assertJsonPath('ad.exchange', true);
        Http::assertSent(fn (HttpRequest $r) => $r['exchange'] === true);

        $stat = RewardedDailyStat::query()->where('rewarded_source_id', $source->id)->sole();
        $this->assertSame([1, 1], [$stat->fills, (int) $stat->exchange_fills]);

        // 1000 paid fills earning $10, plus 3000 exchange fills earning nothing: eCPM stays $10.
        $stat->update(['fills' => 4000, 'exchange_fills' => 3000, 'revenue_micros' => 10_000_000]);
        $this->assertSame(10_000_000, app(RewardedStats::class)->ecpmBySource($zone->id)[$source->id]);
    }

    #[Test]
    public function a_liberty_source_can_refuse_exchange_ads(): void
    {
        $this->connectNetwork();
        Http::fake(['network.test/api/v1/mediation/rewarded/*' => Http::response(null, 204)]);
        $zone = RewardedZone::factory()->create();
        RewardedSource::factory()->for($zone, 'zone')->liberty('ru_abcdefgh12')->create(['allow_exchange' => false]);

        $this->getJson($this->adUrl($zone))->assertNoContent();
        Http::assertSent(fn (HttpRequest $r) => $r['exchange'] === false);
    }

    #[Test]
    public function preflight_allows_json_posts_from_any_origin(): void
    {
        $this->call('OPTIONS', '/api/v1/rewarded/i/abc/complete', server: ['HTTP_ORIGIN' => 'capacitor://localhost'])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
    }

    #[Test]
    public function sync_command_imports_network_revenue_per_unit(): void
    {
        $this->connectNetwork();
        $zone = RewardedZone::factory()->create();
        $source = RewardedSource::factory()->for($zone, 'zone')->liberty('ru_abcdefgh12')->create();
        Http::fake(['network.test/api/v1/publisher/report*' => Http::response(['units' => [
            ['key' => 'ru_abcdefgh12', 'starts' => 90, 'completions' => 80, 'clicks' => 4, 'revenue_micros' => 1_200_000, 'credits_earned_micros' => 4_000_000],
            ['key' => 'ru_someoneelse1', 'completions' => 5],
        ]])]);

        $this->artisan('adserver:sync-rewarded', ['--date' => '2026-12-01'])->assertSuccessful();

        $stat = RewardedDailyStat::query()->where('rewarded_source_id', $source->id)->first();
        $this->assertSame([80, 1_200_000, 4_000_000], [$stat->completions, $stat->revenue_micros, (int) $stat->credits_earned_micros]);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'date=2026-12-01'));
    }
}
