<?php

namespace Tests\Feature;

use App\Enums\RewardedSourceType;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use App\Models\User;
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
        $this->assertSame(RewardedSourceType::Liberty, RewardedSource::query()->sole()->type);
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
        $key = 'lib_'.str_repeat('a', 40);
        $this->put(route('liberty-network.update'), ['url' => 'https://network.test/', 'api_key' => $key])->assertSessionHasNoErrors();

        $settings = app(Settings::class);
        $this->assertSame(['url' => 'https://network.test', 'api_key' => $key], $settings->array(Settings::ADNETWORK_CONNECTION));
        $this->get(route('liberty-network.edit'))->assertOk()->assertDontSee($key);

        // Saving without a key keeps the old one.
        $this->put(route('liberty-network.update'), ['url' => 'https://network2.test'])->assertSessionHasNoErrors();
        $this->assertSame($key, $settings->array(Settings::ADNETWORK_CONNECTION)['api_key']);

        Http::fake(['network2.test/api/v1/publisher/units' => Http::sequence()
            ->push(['units' => [['key' => 'ru_x', 'name' => 'U']]])
            ->push(['message' => 'Unauthenticated.'], 401)]);
        $this->post(route('liberty-network.test'))->assertSessionHas('status', 'Connected: the network lists 1 ad unit(s).');
        $this->post(route('liberty-network.test'))->assertSessionHasErrors('connection');
    }
}
