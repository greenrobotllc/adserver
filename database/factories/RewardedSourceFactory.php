<?php

namespace Database\Factories;

use App\Enums\RewardedSourceType;
use App\Models\RewardedSource;
use App\Models\RewardedZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RewardedSource> */
class RewardedSourceFactory extends Factory
{
    protected $model = RewardedSource::class;

    public function definition(): array
    {
        return [
            'rewarded_zone_id' => RewardedZone::factory(),
            'type' => RewardedSourceType::House,
            'name' => 'House ad',
            'priority' => 100,
            'weight' => 1,
            'enabled' => true,
            'format' => 'video',
            'media_url' => 'https://cdn.example.com/trailer.mp4',
            'media_type' => 'video/mp4',
            'duration_seconds' => 30,
            'min_view_seconds' => 15,
            'headline' => 'Pirates!',
            'cta' => 'Play free',
            'landing_url' => 'https://apps.apple.com/app/id123',
        ];
    }

    public function liberty(string $unit = 'ru_abcdefgh12'): static
    {
        return $this->state(['type' => RewardedSourceType::Liberty, 'name' => 'Liberty', 'priority' => 10,
            'network_unit_key' => $unit, 'format' => null, 'media_url' => null, 'landing_url' => null]);
    }

    public function client(string $network = 'admob'): static
    {
        return $this->state(['type' => RewardedSourceType::Client, 'name' => $network, 'priority' => 5,
            'client_network' => $network, 'client_unit_id' => 'ca-app-pub-1/2', 'client_platforms' => 'ios,android',
            'format' => null, 'media_url' => null, 'landing_url' => null]);
    }
}
