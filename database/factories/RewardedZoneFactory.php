<?php

namespace Database\Factories;

use App\Models\RewardedZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RewardedZone> */
class RewardedZoneFactory extends Factory
{
    protected $model = RewardedZone::class;

    public function definition(): array
    {
        return [
            'name' => 'Zone '.fake()->word(),
            'reward_type' => 'coins',
            'reward_amount' => 50,
            'rewards_per_device_per_day' => 20,
            'enabled' => true,
        ];
    }
}
