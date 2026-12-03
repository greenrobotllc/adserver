<?php

namespace Database\Factories;

use App\Enums\Platform;
use App\Models\AdZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdZone>
 */
class AdZoneFactory extends Factory
{
    protected $model = AdZone::class;

    public function definition(): array
    {
        return [
            'name' => 'Zone '.fake()->unique()->word(),
            'platform' => Platform::Web,
            'width' => 728,
            'height' => 90,
        ];
    }

    public function mobile(Platform $platform = Platform::Ios): static
    {
        return $this->state(['platform' => $platform]);
    }
}
