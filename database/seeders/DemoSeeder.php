<?php

namespace Database\Seeders;

use App\Enums\RewardedSourceType;
use App\Models\RewardedZone;
use App\Models\User;
use App\Services\Rewarded\AdnetworkClient;
use App\Services\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Local demo data (APP_ENV=local only): an admin (admin@example.com /
 * "password") and a rewarded zone with a house video ad.
 *
 * With DEMO_ADNETWORK_URL and DEMO_ADNETWORK_API_KEY set, and that network
 * running, it also connects the Liberty network and adds the publisher's
 * first rewarded unit to the zone (ad-stack/scripts/dev.sh does this).
 */
class DemoSeeder extends Seeder
{
    public function run(Settings $settings, AdnetworkClient $network): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('Demo data is only created when APP_ENV=local.');

            return;
        }

        User::query()->firstOrCreate(['email' => 'admin@example.com'], ['name' => 'Admin', 'password' => 'password']);

        $zone = RewardedZone::query()->firstOrCreate(['name' => 'Demo rewarded zone'], [
            'reward_type' => 'coins', 'reward_amount' => 50, 'rewards_per_device_per_day' => 20, 'enabled' => true,
        ]);

        if ($zone->sources()->where('type', RewardedSourceType::House->value)->doesntExist()) {
            $path = Storage::disk('public')->putFileAs('creatives', database_path('seeders/demo/house-demo.mp4'), 'house-demo.mp4');
            $zone->sources()->create([
                'type' => RewardedSourceType::House, 'name' => 'Cross-promo: my other game', 'priority' => 100, 'weight' => 1,
                'enabled' => true, 'format' => 'video', 'media_url' => Storage::disk('public')->url($path),
                'media_type' => 'video/mp4', 'duration_seconds' => 6, 'min_view_seconds' => 5,
                'headline' => 'Try my other game', 'body' => 'House ads fill whenever the network has nothing.',
                'cta' => 'Get it free', 'advertiser' => 'GreenRobot', 'landing_url' => 'https://apps.apple.com/',
            ]);
        }

        $url = env('DEMO_ADNETWORK_URL');
        $key = env('DEMO_ADNETWORK_API_KEY');
        if (! $url || ! $key) {
            return;
        }
        $settings->put(Settings::ADNETWORK_CONNECTION, ['url' => rtrim($url, '/'), 'api_key' => $key]);

        try {
            $unit = collect($network->units())->firstWhere('format', 'rewarded');
        } catch (Throwable $e) {
            $this->command?->warn("Liberty network not reachable at {$url}: {$e->getMessage()}");

            return;
        }
        if ($unit && $zone->sources()->where('network_unit_key', $unit['key'])->doesntExist()) {
            $zone->sources()->create([
                'type' => RewardedSourceType::Liberty, 'name' => 'Liberty: '.$unit['name'], 'priority' => 10,
                'weight' => 1, 'enabled' => true, 'network_unit_key' => $unit['key'],
            ]);
        }
        $this->command?->info("Rewarded zone key: {$zone->public_key}");
    }
}
