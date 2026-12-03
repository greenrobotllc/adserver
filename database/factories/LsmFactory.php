<?php

namespace Database\Factories;

use App\Models\Lsm;
use Database\Factories\Concerns\MapsToZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lsm>
 */
class LsmFactory extends Factory
{
    use MapsToZone;

    protected $model = Lsm::class;

    public function definition(): array
    {
        return [
            'name' => 'LSM '.fake()->word(),
            'adhead' => '<script src="https://ads.lfstmedia.com/getad?site=1"></script>',
            'adcode' => '<script>LSM_Slot({adkey: "abc"});</script>',
        ];
    }
}
