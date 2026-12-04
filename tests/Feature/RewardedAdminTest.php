<?php

namespace Tests\Feature;

use App\Enums\RewardedSourceType;
use App\Models\ProviderSetting;
use App\Models\RewardedDailyStat;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use App\Models\User;
use App\Services\Rewarded\AdnetworkClient;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RewardedAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    #[Test]
    public function admin_creates_a_zone_and_sees_its_integration_snippet(): void
    {
        $this->post(route('rewarded-zones.store'), [
            'name' => 'Pirates gold', 'reward_type' => 'gold', 'reward_amount' => 100,
            'rewards_per_device_per_day' => 10, 'enabled' => '1',
        ])->assertRedirect();

        $zone = RewardedZone::query()->sole();
        $this->assertMatchesRegularExpression('/^rz_[a-z0-9]{20}$/', $zone->public_key);
        $this->assertNotSame($zone->secret, $zone->getRawOriginal('secret'), 'secret must be encrypted at rest');

        $this->get(route('rewarded-zones.edit', $zone))->assertOk()
            ->assertSee($zone->public_key)->assertSee('RewardedAd(unitID:', false);
        $this->get(route('rewarded-zones.index'))->assertOk()->assertSee('Pirates gold');
    }

    #[Test]
    public function callback_must_be_https(): void
    {
        $this->post(route('rewarded-zones.store'), [
            'name' => 'Zone', 'reward_type' => 'coins', 'reward_amount' => 1, 'rewards_per_device_per_day' => 5,
            'callback_url' => 'http://insecure.example.com/cb',
        ])->assertSessionHasErrors('callback_url');

        $this->post(route('rewarded-zones.store'), [
            'name' => 'Zone', 'reward_type' => 'coins', 'reward_amount' => 1, 'rewards_per_device_per_day' => 5,
            'callback_url' => 'https://169.254.169.254/latest/meta-data/',
        ])->assertSessionHasErrors('callback_url');
    }

    #[Test]
    public function admin_adds_a_house_ad_with_an_uploaded_video(): void
    {
        Storage::fake('public');
        $zone = RewardedZone::factory()->create();

        $this->post(route('rewarded-sources.store', $zone), [
            'type' => 'house', 'name' => 'Cross promo', 'priority' => 100, 'weight' => 1, 'enabled' => '1',
            'format' => 'video', 'media' => UploadedFile::fake()->create('trailer.mp4', 2048, 'video/mp4'),
            'duration_seconds' => 30, 'min_view_seconds' => 15, 'headline' => '<b>Pirates</b>',
            'landing_url' => 'https://apps.apple.com/app/id1',
        ])->assertSessionHasNoErrors();

        $source = RewardedSource::query()->sole();
        $this->assertStringContainsString('/storage/creatives/', $source->media_url);
        Storage::disk('public')->assertExists('creatives/'.basename($source->media_url));
        // Ad text is escaped in the admin.
        $this->get(route('rewarded-zones.edit', $zone))->assertSee('&lt;b&gt;Pirates', false);
    }

    #[Test]
    public function house_ads_reject_non_media_uploads_and_bad_timings(): void
    {
        Storage::fake('public');
        $zone = RewardedZone::factory()->create();

        $this->post(route('rewarded-sources.store', $zone), [
            'type' => 'house', 'name' => 'x', 'priority' => 1, 'weight' => 1, 'format' => 'video',
            'media' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php'),
            'duration_seconds' => 10, 'min_view_seconds' => 20, 'landing_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors(['media', 'min_view_seconds', 'landing_url']);
        $this->assertSame(0, RewardedSource::query()->count());
    }

    #[Test]
    public function liberty_units_are_listed_from_the_connected_network(): void
    {
        app(Settings::class)->put(Settings::ADNETWORK_CONNECTION, ['url' => 'https://network.test', 'api_key' => str_repeat('k', 40)]);
        Http::fake(['network.test/api/v1/publisher/units' => Http::response(['units' => [
            ['key' => 'ru_abcdefgh12', 'name' => 'Mac gold', 'format' => 'rewarded', 'site' => 'Pirates', 'platform' => 'macos'],
            ['key' => 'bu_banner', 'name' => 'Banner', 'format' => 'banner'],
        ]])]);
        $zone = RewardedZone::factory()->create();

        $this->get(route('rewarded-zones.edit', $zone))->assertOk()
            ->assertSee('Mac gold')->assertDontSee('>Banner', false);

        $this->post(route('rewarded-sources.store', $zone), [
            'type' => 'liberty', 'name' => 'Liberty', 'priority' => 10, 'weight' => 1, 'enabled' => '1',
            'network_unit_key' => 'ru_abcdefgh12',
        ])->assertSessionHasNoErrors();
        $source = RewardedSource::query()->sole();
        $this->assertSame([RewardedSourceType::Liberty, false], [$source->type, $source->allow_exchange], 'unticked: paid ads only');

        $this->put(route('rewarded-sources.update', [$zone, $source]), [
            'type' => 'liberty', 'name' => 'Liberty', 'priority' => 10, 'weight' => 1, 'enabled' => '1',
            'network_unit_key' => 'ru_abcdefgh12', 'allow_exchange' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($source->fresh()->allow_exchange);
        $this->get(route('rewarded-zones.edit', $zone))->assertSee('Allow exchange ads');
    }

    #[Test]
    public function sources_cannot_be_edited_through_another_zone(): void
    {
        $zone = RewardedZone::factory()->create();
        $other = RewardedSource::factory()->create();

        $this->delete(route('rewarded-sources.destroy', [$zone, $other]))->assertNotFound();
        $this->assertModelExists($other);
    }

    #[Test]
    public function network_connection_is_saved_encrypted_and_tested(): void
    {
        Http::fake([
            'network.test/api/v1/publisher/units' => Http::response(['units' => [
                ['key' => 'ru_abcdefgh12', 'name' => 'Mac gold', 'format' => 'rewarded', 'site' => 'Pirates', 'platform' => 'macos', 'approved' => true],
                ['key' => 'banner-uuid-1', 'name' => 'Footer', 'format' => 'banner', 'site' => 'Blog', 'platform' => 'web'],
            ]]),
            'network2.test/*' => Http::response(['message' => 'Unauthenticated.'], 401),
        ]);
        $key = 'lan_'.str_repeat('a', 40);

        $this->put(route('liberty-network.update'), ['url' => 'https://network.test/', 'api_key' => $key])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Connected to the Liberty network.');

        $settings = app(Settings::class);
        $this->assertSame(['url' => 'https://network.test', 'api_key' => $key], $settings->array(Settings::ADNETWORK_CONNECTION));
        $this->assertNotSame($key, ProviderSetting::query()->where('type', Settings::ADNETWORK_CONNECTION)->value('config'));

        // The page lists the units, never the key, and offers to add the rewarded one to a zone.
        $zone = RewardedZone::factory()->create(['name' => 'Gold zone']);
        $this->get(route('liberty-network.edit'))->assertOk()
            ->assertSee('Connected')->assertSee('Mac gold')->assertSee('Footer')
            ->assertSee('data-form-action="'.url('rewarded-zones/__ID__/sources').'"', false)
            ->assertSee('<option value="'.$zone->id.'">Gold zone</option>', false)
            ->assertSee('<input type="hidden" name="allow_exchange" value="1">', false) // added units keep exchange on
            ->assertDontSee($key);
        $this->get(route('dashboard'))->assertOk()->assertSee('1 rewarded and')->assertDontSee($key);

        // Saving without a key keeps the old one; a rejected key is reported.
        $this->put(route('liberty-network.update'), ['url' => 'https://network2.test'])
            ->assertSessionHasErrors(['connection' => 'Saved, but: The network rejected the API key.']);
        $this->assertSame($key, $settings->array(Settings::ADNETWORK_CONNECTION)['api_key']);
        $this->post(route('liberty-network.test'))->assertSessionHasErrors('connection');
    }

    #[Test]
    public function legacy_dashboard_liberty_key_still_connects(): void
    {
        app(Settings::class)->put(Settings::LIBERTY_ACCOUNT, ['liberty_id' => '7', 'liberty_key' => 'old-key']);
        config(['adserver.adnetwork_url' => 'https://network.test']);

        $this->assertTrue(app(AdnetworkClient::class)->configured());
        $this->assertSame('old-key', app(AdnetworkClient::class)->apiKey());
    }

    #[Test]
    public function banner_ad_form_offers_the_networks_banner_units(): void
    {
        app(Settings::class)->put(Settings::ADNETWORK_CONNECTION, ['url' => 'https://network.test', 'api_key' => str_repeat('k', 40)]);
        Http::fake(['network.test/api/v1/publisher/units' => Http::response(['units' => [
            ['key' => 'banner-uuid-1', 'name' => 'Footer', 'format' => 'banner', 'site' => 'Blog'],
        ]])]);

        $this->get(route('ads.liberty.index').'?unit=banner-uuid-1')->assertOk()
            ->assertSee('<datalist id="liberty-banner-units">', false)
            ->assertSee('value="banner-uuid-1"', false);
    }

    #[Test]
    public function test_fill_reports_which_source_answered(): void
    {
        $zone = RewardedZone::factory()->create();
        RewardedSource::factory()->for($zone, 'zone')->create(['name' => 'My trailer', 'headline' => 'Try Pirates']);

        $this->post(route('rewarded-zones.test', $zone), ['platform' => 'macos'])->assertRedirect();
        $this->get(route('rewarded-zones.edit', $zone))->assertOk()
            ->assertSee('Filled')->assertSee('My trailer')->assertSee('Try Pirates');

        $empty = RewardedZone::factory()->create();
        $this->post(route('rewarded-zones.test', $empty))->assertRedirect();
        $this->get(route('rewarded-zones.edit', $empty))->assertSee('No fill');
    }

    #[Test]
    public function dashboard_shows_connection_problems_and_rewarded_totals(): void
    {
        app(Settings::class)->put(Settings::ADNETWORK_CONNECTION, ['url' => 'https://network.test', 'api_key' => str_repeat('k', 40)]);
        Http::fake(['network.test/*' => Http::response(['message' => 'Unauthenticated.'], 401)]);
        $zone = RewardedZone::factory()->create();
        RewardedDailyStat::query()->create(['date' => now('UTC')->toDateString(), 'rewarded_zone_id' => $zone->id,
            'rewarded_source_id' => 1, 'requests' => 10, 'fills' => 8, 'completions' => 6, 'revenue_micros' => 90_000]);

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Connection problem')->assertSee('The network rejected the API key.')
            ->assertSee('80%')->assertSee('$0.09');
    }
}
