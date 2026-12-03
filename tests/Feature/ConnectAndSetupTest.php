<?php

namespace Tests\Feature;

use App\Enums\RewardedSourceType;
use App\Http\Controllers\Rewarded\LibertyConnectionController;
use App\Models\RewardedDailyStat;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use App\Models\User;
use App\Services\Admob\AdmobClient;
use App\Services\Rewarded\RewardedStats;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ConnectAndSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function connected(): void
    {
        app(Settings::class)->put(Settings::ADNETWORK_CONNECTION, ['url' => 'https://adnetwork.test', 'api_key' => 'lat_'.str_repeat('a', 48), 'via' => 'connect']);
    }

    #[Test]
    public function connect_sends_the_admin_to_the_network_with_pkce(): void
    {
        $this->get(route('liberty-network.edit'))->assertOk()
            ->assertSee('Connect to the Liberty Ad Network')->assertSee('https://adnetwork.greenrobot.com');

        $page = $this->post(route('liberty-network.connect'), ['url' => 'https://adnetwork.test/'])->assertOk()->getContent();
        preg_match('/<a href="([^"]+)" class="btn btn-primary" data-auto-follow/', $page, $m);
        $location = html_entity_decode($m[1]);
        $this->assertStringStartsWith('https://adnetwork.test/connect/authorize?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $pending = session(LibertyConnectionController::SESSION_KEY);

        $this->assertSame(route('liberty-network.callback'), $q['redirect_uri']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame($pending['state'], $q['state']);
        $this->assertSame(rtrim(strtr(base64_encode(hash('sha256', $pending['verifier'], true)), '+/', '-_'), '='), $q['code_challenge']);
        $this->assertStringNotContainsString($pending['verifier'], $location);
    }

    #[Test]
    public function callback_exchanges_the_code_and_stores_the_connection(): void
    {
        Http::fake([
            'adnetwork.test/api/v1/connect/token' => Http::response(['access_token' => 'lat_new_token_0123456789', 'token_type' => 'Bearer',
                'publisher' => ['name' => 'Andy', 'email' => 'andy@example.com'], 'network' => ['name' => 'Liberty Ad Network', 'url' => 'https://adnetwork.test']]),
            'adnetwork.test/api/v1/publisher/units' => Http::response(['units' => []]),
        ]);
        $this->withSession([LibertyConnectionController::SESSION_KEY => ['url' => 'https://adnetwork.test', 'state' => 'st4te', 'verifier' => str_repeat('v', 64)]]);

        $this->get(route('liberty-network.callback', ['code' => 'c0de', 'state' => 'st4te']))
            ->assertRedirect(route('liberty-network.edit'))
            ->assertSessionHas('status', 'Connected to Liberty Ad Network as andy@example.com. Next: set up a game.');

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://adnetwork.test/api/v1/connect/token'
            && $r['code'] === 'c0de' && $r['code_verifier'] === str_repeat('v', 64) && $r['redirect_uri'] === route('liberty-network.callback'));
        $connection = app(Settings::class)->array(Settings::ADNETWORK_CONNECTION);
        $this->assertSame(['https://adnetwork.test', 'lat_new_token_0123456789', 'connect'], [$connection['url'], $connection['api_key'], $connection['via']]);
        $this->get(route('liberty-network.edit'))->assertSee('andy@example.com')->assertDontSee('lat_new_token_0123456789');
    }

    #[Test]
    public function callback_rejects_wrong_state_and_cancelled_requests(): void
    {
        Http::fake();
        $this->withSession([LibertyConnectionController::SESSION_KEY => ['url' => 'https://adnetwork.test', 'state' => 'st4te', 'verifier' => 'v']]);
        $this->get(route('liberty-network.callback', ['code' => 'c', 'state' => 'forged']))->assertSessionHasErrors('connection');

        $this->withSession([LibertyConnectionController::SESSION_KEY => ['url' => 'https://adnetwork.test', 'state' => 'st4te', 'verifier' => 'v']]);
        $this->get(route('liberty-network.callback', ['error' => 'access_denied', 'state' => 'st4te']))->assertSessionHasErrors('connection');

        Http::assertNothingSent();
        $this->assertSame([], app(Settings::class)->array(Settings::ADNETWORK_CONNECTION));
    }

    #[Test]
    public function disconnect_revokes_the_token_on_the_network(): void
    {
        $this->connected();
        Http::fake(['adnetwork.test/*' => Http::response(['revoked' => true])]);

        $this->delete(route('liberty-network.disconnect'))->assertRedirect(route('liberty-network.edit'));

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/api/v1/connect/token'));
        $this->assertSame([], app(Settings::class)->array(Settings::ADNETWORK_CONNECTION));
    }

    #[Test]
    public function setting_up_a_game_creates_app_unit_and_zone(): void
    {
        $this->connected();
        Http::fake([
            'adnetwork.test/api/v1/publisher/me' => Http::response(['platforms' => ['macos' => 'macOS', 'ios' => 'iOS']]),
            'adnetwork.test/api/v1/publisher/sites' => Http::sequence()
                ->push(['sites' => []])
                ->push(['site' => ['id' => 'site-uuid', 'name' => 'Pirates', 'platform' => 'macos', 'approval_status' => 'pending']], 201),
            'adnetwork.test/api/v1/publisher/sites/site-uuid/units' => Http::response(['unit' => [
                'key' => 'ru_abcdefghij0123456789', 'name' => 'Extra gold', 'format' => 'rewarded', 'approved' => false]], 201),
            'adnetwork.test/api/v1/publisher/units' => Http::response(['units' => []]),
        ]);

        $this->get(route('games.create'))->assertOk()->assertSee('macOS');
        $this->post(route('games.store'), [
            'name' => 'Pirates', 'platform' => 'macos', 'url' => 'https://apps.apple.com/app/id1',
            'unit_name' => 'Extra gold', 'reward_amount' => 100, 'reward_type' => 'gold', 'rewards_per_device_per_day' => 10,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $zone = RewardedZone::query()->sole();
        $this->assertSame(['Pirates – Extra gold', 'gold', 100, 10], [$zone->name, $zone->reward_type, $zone->reward_amount, $zone->rewards_per_device_per_day]);
        $source = $zone->sources()->sole();
        $this->assertSame([RewardedSourceType::Liberty, 'ru_abcdefghij0123456789'], [$source->type, $source->network_unit_key]);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://adnetwork.test/api/v1/publisher/sites' && $r->method() === 'POST'
            && $r['platform'] === 'macos' && $r->hasHeader('Authorization', 'Bearer lat_'.str_repeat('a', 48)));
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/units') && $r['format'] === 'rewarded' && $r['reward_amount'] === 100);
    }

    #[Test]
    public function setup_shows_network_validation_errors_and_needs_a_connection(): void
    {
        $this->get(route('games.create'))->assertRedirect(route('liberty-network.edit'));

        $this->connected();
        Http::fake(['adnetwork.test/api/v1/publisher/sites' => Http::response(['message' => 'invalid', 'errors' => ['url' => ['The url field must be a valid URL.']]], 422)]);
        $this->post(route('games.store'), [
            'name' => 'Pirates', 'platform' => 'macos', 'url' => 'https://x.test', 'unit_name' => 'Gold',
            'reward_amount' => 1, 'reward_type' => 'gold', 'rewards_per_device_per_day' => 5,
        ])->assertSessionHasErrors('url');
        $this->assertSame(0, RewardedZone::query()->count());
    }

    #[Test]
    public function admob_page_guides_setup_and_adds_units_as_client_sources(): void
    {
        $this->get(route('admob.edit'))->assertOk()->assertSee('Google API');

        $zone = RewardedZone::factory()->create(['name' => 'iOS gold']);
        $this->post(route('admob.add'), ['zone_id' => $zone->id, 'unit_id' => 'ca-app-pub-123/456', 'name' => 'Gold', 'platform' => 'ios'])
            ->assertSessionHasNoErrors();
        $source = RewardedSource::query()->sole();
        $this->assertSame([RewardedSourceType::Client, 'admob', 'ca-app-pub-123/456', ['ios']],
            [$source->type, $source->client_network, $source->client_unit_id, $source->clientPlatforms()]);

        $this->post(route('admob.add'), ['zone_id' => $zone->id, 'unit_id' => 'javascript:x', 'name' => 'x', 'platform' => 'macos'])
            ->assertSessionHasErrors(['unit_id', 'platform']);
    }

    #[Test]
    public function hourly_sync_imports_admob_earnings(): void
    {
        $zone = RewardedZone::factory()->create();
        $source = RewardedSource::factory()->for($zone, 'zone')->client('admob')->create(['client_unit_id' => 'ca-app-pub-1/2']);
        $this->app->instance(AdmobClient::class, new class extends AdmobClient
        {
            public function __construct() {}

            public function ready(): bool
            {
                return true;
            }

            public function account(): ?string
            {
                return 'accounts/pub-1';
            }

            public function rewardedEarnings(string $account, string $date): array
            {
                return ['ca-app-pub-1/2' => ['impressions' => 40, 'revenue_micros' => 600_000]];
            }
        });

        // The adserver itself counted 40 fills of this source that day.
        app(RewardedStats::class)->bump($zone->id, $source->id, 'fills', 40, now('UTC')->toDateString());

        $this->artisan('adserver:sync-rewarded', ['--date' => now('UTC')->toDateString()])->assertSuccessful();

        $stat = RewardedDailyStat::query()->where('rewarded_source_id', $source->id)->sole();
        $this->assertSame([40, 600_000], [$stat->completions, $stat->revenue_micros]);
        // $15 eCPM measured: 600,000 micros over 40 views, used for eCPM ordering.
        $this->assertSame(15_000_000, app(RewardedStats::class)->ecpmBySource($zone->id, 30, 1)[$source->id]);
    }
}
