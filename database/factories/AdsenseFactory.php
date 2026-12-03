<?php

namespace Database\Factories;

use App\Models\Adsense;
use Database\Factories\Concerns\MapsToZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Adsense>
 */
class AdsenseFactory extends Factory
{
    use MapsToZone;

    protected $model = Adsense::class;

    public function definition(): array
    {
        return [
            'name' => 'AdSense '.fake()->word(),
            'adcode' => '<ins class="adsbygoogle" data-ad-client="ca-pub-0000000000000000" data-ad-slot="1234567890"></ins>',
            'adsense_zone' => 0,
        ];
    }
}
