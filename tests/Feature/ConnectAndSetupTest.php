<?php

namespace Tests\Feature;

use App\Enums\RewardedSourceType;
use App\Http\Controllers\GoogleOAuthController;
use App\Http\Controllers\Rewarded\LibertyConnectionController;
use App\Models\RewardedDailyStat;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use App\Models\User;
use App\Services\Admob\AdmobClient;
use App\Services\Reporting\GoogleClientFactory;
use App\Services\Rewarded\AdnetworkClient;
use App\Services\Rewarded\RewardedStats;
use App\Services\Settings;
use Google\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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
        $this->assertSame(['disconnected' => true], app(Settings::class)->array(Settings::ADNETWORK_CONNECTION));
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

    #[Test]
    public function public_networks_must_use_https(): void
    {
        $this->post(route('liberty-network.connect'), ['url' => 'http://adnetwork.example.com'])->assertSessionHasErrors('url');
        $this->put(route('liberty-network.update'), ['url' => 'http://adnetwork.example.com', 'api_key' => str_repeat('k', 30)])->assertSessionHasErrors('url');
        $this->post(route('liberty-network.connect'), ['url' => 'http://127.0.0.1:8001'])->assertOk();
        $this->post(route('liberty-network.connect'), ['url' => 'https://adnetwork.example.com'])->assertOk();
    }

    #[Test]
    public function disconnect_overrides_environment_credentials_and_reports_failed_revocation(): void
    {
        config(['adserver.adnetwork_url' => 'https://adnetwork.test', 'adserver.adnetwork_api_key' => 'env-key-0123456789']);
        $this->connected();
        Http::fake(['adnetwork.test/*' => Http::response(['error' => 'down'], 503)]);

        $this->delete(route('liberty-network.disconnect'))->assertSessionHasErrors('connection');

        $network = app(AdnetworkClient::class);
        $this->assertFalse($network->configured(), 'ADNETWORK_URL/API_KEY must not silently reconnect');
        $this->assertNull($network->apiKey());
    }

    #[Test]
    public function the_internal_address_is_only_used_for_its_own_network(): void
    {
        config(['adserver.adnetwork_url' => 'https://adnetwork.test', 'adserver.adnetwork_internal_url' => 'http://adnetwork:8080']);
        $network = app(AdnetworkClient::class);

        $this->assertSame('http://adnetwork:8080', $network->baseUrlFor('https://adnetwork.test/'));
        $this->assertSame('https://other-network.test', $network->baseUrlFor('https://other-network.test'));

        Http::fake(['adnetwork:8080/api/v1/connect/token' => Http::response(['access_token' => 'lat_x', 'publisher' => ['email' => 'a@b.c'], 'network' => ['name' => 'N']]),
            'adnetwork:8080/*' => Http::response(['units' => []])]);
        $this->withSession([LibertyConnectionController::SESSION_KEY => ['url' => 'https://adnetwork.test', 'state' => 's', 'verifier' => str_repeat('v', 64)]]);
        $this->get(route('liberty-network.callback', ['code' => 'c', 'state' => 's']))->assertSessionHasNoErrors();
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'http://adnetwork:8080/api/v1/connect/token');
    }

    #[Test]
    public function a_failed_unit_keeps_the_created_app_selected_for_the_retry(): void
    {
        $this->connected();
        Http::fake([
            'adnetwork.test/api/v1/publisher/sites' => Http::response(['site' => ['id' => 'site-uuid', 'name' => 'Pirates', 'approval_status' => 'pending']], 201),
            'adnetwork.test/api/v1/publisher/sites/site-uuid/units' => Http::response(['message' => 'x', 'errors' => ['reward_type' => ['Bad reward type.']]], 422),
        ]);

        $this->post(route('games.store'), [
            'name' => 'Pirates', 'platform' => 'macos', 'url' => 'https://apps.apple.com/app/id1', 'unit_name' => 'Gold',
            'reward_amount' => 5, 'reward_type' => 'gold', 'rewards_per_device_per_day' => 5,
        ])->assertSessionHasErrors(['reward_type', 'network'])->assertSessionHasInput('site_id', 'site-uuid');
        $this->assertSame(0, RewardedZone::query()->count());
    }

    #[Test]
    public function hidden_new_app_fields_do_not_block_an_existing_app(): void
    {
        $this->connected();
        Http::fake([
            'adnetwork.test/api/v1/publisher/sites' => Http::response(['sites' => [['id' => 'site-uuid', 'name' => 'Pirates', 'approval_status' => 'approved']]]),
            'adnetwork.test/api/v1/publisher/sites/site-uuid/units' => Http::response(['unit' => ['key' => 'ru_abcdefghij0123456789', 'name' => 'Gold']], 201),
            'adnetwork.test/api/v1/publisher/units' => Http::response(['units' => []]),
        ]);

        $this->post(route('games.store'), [
            'site_id' => 'site-uuid', 'name' => 'x', 'url' => 'not a url', 'unit_name' => 'Gold',
            'reward_amount' => 5, 'reward_type' => 'gold', 'rewards_per_device_per_day' => 5,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, RewardedZone::query()->count());
    }

    #[Test]
    public function google_connect_does_not_reuse_an_old_admob_return_page(): void
    {
        app(Settings::class)->put(Settings::GOOGLE_CLIENT_SECRETS, ['web' => ['client_id' => 'id', 'client_secret' => 's',
            'auth_uri' => 'https://accounts.google.com/o/oauth2/auth', 'token_uri' => 'https://oauth2.googleapis.com/token']]);
        $this->withSession([GoogleOAuthController::RETURN_KEY => 'admob']);

        $this->post(route('google.connect'))->assertRedirect();
        $this->assertFalse(session()->has(GoogleOAuthController::RETURN_KEY));
    }

    #[Test]
    public function shared_units_split_imported_numbers_by_each_zones_fills(): void
    {
        $this->assertSame([1, 2], RewardedStats::apportion(3, [1, 2]));
        $this->assertSame([34, 33, 33], RewardedStats::apportion(100, [1, 1, 1]));
        $this->assertSame([0, 0], RewardedStats::apportion(0, [5, 5]));

        app(Settings::class)->put(Settings::ADNETWORK_CONNECTION, ['url' => 'https://adnetwork.test', 'api_key' => 'k']);
        $zoneA = RewardedZone::factory()->create();
        $zoneB = RewardedZone::factory()->create();
        $a = RewardedSource::factory()->for($zoneA, 'zone')->liberty('ru_shared000001')->create();
        $b = RewardedSource::factory()->for($zoneB, 'zone')->liberty('ru_shared000001')->create();
        $stats = app(RewardedStats::class);
        $stats->bump($zoneA->id, $a->id, 'fills', 100, '2026-12-01');
        $stats->bump($zoneB->id, $b->id, 'fills', 900, '2026-12-01');
        Http::fake(['adnetwork.test/api/v1/publisher/report*' => Http::response(['units' => [
            ['key' => 'ru_shared000001', 'completions' => 1000, 'revenue_micros' => 10_000_000],
        ]])]);

        $this->artisan('adserver:sync-rewarded', ['--date' => '2026-12-01'])->assertSuccessful();

        $rows = RewardedDailyStat::query()->whereIn('rewarded_source_id', [$a->id, $b->id])->orderBy('rewarded_source_id')->get();
        $this->assertSame([[100, 1_000_000], [900, 9_000_000]], $rows->map(fn ($r) => [$r->completions, $r->revenue_micros])->all());
    }

    #[Test]
    public function admob_reports_are_requested_in_usd(): void
    {
        $factory = new class(app(Settings::class)) extends GoogleClientFactory
        {
            public function authorized(): ?Client
            {
                $client = new Client;
                $client->setAccessToken(['access_token' => 'ya29.test', 'expires_in' => 3600, 'created' => time()]);

                return $client;
            }
        };
        Http::fake(['admob.googleapis.com/*' => Http::response([['header' => []], ['row' => ['dimensionValues' => ['AD_UNIT' => ['value' => 'ca-app-pub-1/2']],
            'metricValues' => ['ESTIMATED_EARNINGS' => ['microsValue' => '250000'], 'IMPRESSIONS' => ['integerValue' => '10']]]], ['footer' => []]])]);

        $rows = (new AdmobClient($factory))->rewardedEarnings('accounts/pub-1', '2026-12-01');

        $this->assertSame(['ca-app-pub-1/2' => ['impressions' => 10, 'revenue_micros' => 250000]], $rows);
        Http::assertSent(fn (HttpRequest $r) => $r['reportSpec']['localizationSettings']['currencyCode'] === 'USD'
            && $r->hasHeader('Authorization', 'Bearer ya29.test'));
    }

    #[Test]
    public function choosing_a_new_app_with_an_empty_site_id_still_creates_it(): void
    {
        $this->connected();
        Http::fake([
            'adnetwork.test/api/v1/publisher/sites' => Http::response(['site' => ['id' => 'new-site', 'name' => 'Ships', 'approval_status' => 'pending']], 201),
            'adnetwork.test/api/v1/publisher/sites/new-site/units' => Http::response(['unit' => ['key' => 'ru_abcdefghij0123456789', 'name' => 'Gold']], 201),
            'adnetwork.test/api/v1/publisher/units' => Http::response(['units' => []]),
        ]);

        $this->post(route('games.store'), [
            'site_id' => '', 'name' => 'Ships', 'platform' => 'macos', 'url' => 'https://apps.apple.com/app/id2',
            'unit_name' => 'Gold', 'reward_amount' => 5, 'reward_type' => 'gold', 'rewards_per_device_per_day' => 5,
        ])->assertSessionHasNoErrors();

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r->url() === 'https://adnetwork.test/api/v1/publisher/sites' && $r['name'] === 'Ships');
        $this->assertSame(1, RewardedZone::query()->count());

        // Without a site_id, the new-app fields are still required.
        $this->post(route('games.store'), ['site_id' => '', 'unit_name' => 'Gold', 'reward_amount' => 5, 'reward_type' => 'gold', 'rewards_per_device_per_day' => 5])
            ->assertSessionHasErrors(['name', 'url', 'platform']);
    }

    #[Test]
    public function an_admob_unit_can_only_be_in_one_zone(): void
    {
        $a = RewardedZone::factory()->create(['name' => 'Zone A']);
        $b = RewardedZone::factory()->create(['name' => 'Zone B']);
        $unit = ['unit_id' => 'ca-app-pub-123/456', 'name' => 'Gold', 'platform' => 'ios'];

        $this->post(route('admob.add'), ['zone_id' => $a->id] + $unit)->assertSessionHasNoErrors();
        $this->post(route('admob.add'), ['zone_id' => $a->id] + $unit)->assertSessionHasNoErrors(); // same zone: no-op
        $this->post(route('admob.add'), ['zone_id' => $b->id] + $unit)->assertSessionHasErrors('unit_id');

        // The manual "client SDK network" form enforces the same rule, in other zones and the same zone.
        foreach ([$b, $a] as $zone) {
            $this->post(route('rewarded-sources.store', $zone), [
                'type' => 'client', 'name' => 'AdMob', 'priority' => 5, 'weight' => 1, 'client_network' => 'admob',
                'client_unit_id' => 'ca-app-pub-123/456', 'client_platforms' => ['ios'],
            ])->assertSessionHasErrors('client_unit_id');
        }

        $this->assertSame([$a->id], RewardedSource::query()->pluck('rewarded_zone_id')->all());
    }

    #[Test]
    public function turning_an_admob_source_into_a_house_ad_releases_the_unit(): void
    {
        Storage::fake('public');
        $a = RewardedZone::factory()->create();
        $b = RewardedZone::factory()->create();
        $source = RewardedSource::factory()->for($a, 'zone')->client('admob')->create(['client_unit_id' => 'ca-app-pub-1/2']);

        $this->put(route('rewarded-sources.update', [$a, $source]), [
            'type' => 'house', 'name' => 'Trailer', 'priority' => 100, 'weight' => 1, 'format' => 'video',
            'media_url' => 'https://cdn.example.com/t.mp4', 'duration_seconds' => 30, 'min_view_seconds' => 15,
            'landing_url' => 'https://apps.apple.com/app/id1',
        ])->assertSessionHasNoErrors();
        $this->assertNull($source->fresh()->client_unit_id);

        $this->post(route('admob.add'), ['zone_id' => $b->id, 'unit_id' => 'ca-app-pub-1/2', 'name' => 'Gold', 'platform' => 'ios'])
            ->assertSessionHasNoErrors();
    }

    #[Test]
    public function existing_duplicate_client_units_are_disabled_not_deleted_by_the_migration(): void
    {
        $migration = require database_path('migrations/2026_12_03_000200_unique_client_sdk_units.php');
        $migration->down();
        $zones = RewardedZone::factory()->count(2)->create();
        $first = RewardedSource::factory()->for($zones[0], 'zone')->client('admob')->create(['client_unit_id' => 'ca-app-pub-9/9']);
        $dupe = RewardedSource::factory()->for($zones[1], 'zone')->client('admob')->create(['client_unit_id' => 'ca-app-pub-9/9']);
        // A house ad that still carries an old AdMob identity is cleaned, not disabled.
        $house = RewardedSource::factory()->for($zones[1], 'zone')->create(['client_network' => 'admob', 'client_unit_id' => 'ca-app-pub-9/9']);
        // Two 255-character ids: the suffix must survive truncation.
        $long = str_repeat('x', 255);
        RewardedSource::factory()->for($zones[0], 'zone')->client('admob')->create(['client_unit_id' => $long]);
        $longDupe = RewardedSource::factory()->for($zones[1], 'zone')->client('admob')->create(['client_unit_id' => $long]);

        $migration->up();

        $this->assertTrue($house->fresh()->enabled);
        $this->assertNull($house->fresh()->client_unit_id);
        $this->assertSame(255, mb_strlen($longDupe->fresh()->client_unit_id));
        $this->assertStringEndsWith(' (duplicate #'.$longDupe->id.')', $longDupe->fresh()->client_unit_id);

        $this->assertTrue($first->fresh()->enabled);
        $this->assertSame('ca-app-pub-9/9', $first->fresh()->client_unit_id);
        $this->assertFalse($dupe->fresh()->enabled);
        $this->assertStringContainsString('(duplicate #', $dupe->fresh()->client_unit_id);

        $this->expectException(UniqueConstraintViolationException::class);
        RewardedSource::factory()->for($zones[1], 'zone')->client('admob')->create(['client_unit_id' => 'ca-app-pub-9/9']);
    }
}
