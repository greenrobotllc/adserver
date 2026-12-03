<?php

namespace Database\Factories;

use App\Models\Liberty;
use Database\Factories\Concerns\MapsToZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Liberty>
 */
class LibertyFactory extends Factory
{
    use MapsToZone;

    protected $model = Liberty::class;

    public function definition(): array
    {
        return [
            'name' => 'Liberty '.fake()->word(),
            'ad_unit_id' => (string) fake()->numberBetween(1, 9999),
            'liberty_zone' => '',
        ];
    }
}
