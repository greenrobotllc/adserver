<?php

namespace Database\Factories;

use App\Models\CustomAd;
use Database\Factories\Concerns\MapsToZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomAd>
 */
class CustomAdFactory extends Factory
{
    use MapsToZone;

    protected $model = CustomAd::class;

    public function definition(): array
    {
        return [
            'name' => 'House '.fake()->unique()->word(),
            'rpm' => fake()->randomFloat(3, 0, 5),
            'adcode' => '<a href="https://example.com">House ad</a>',
        ];
    }
}
