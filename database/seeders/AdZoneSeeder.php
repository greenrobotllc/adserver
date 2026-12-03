<?php

namespace Database\Seeders;

use App\Models\AdZone;
use Illuminate\Database\Seeder;

class AdZoneSeeder extends Seeder
{
    public function run(): void
    {
        if (AdZone::query()->doesntExist()) {
            AdZone::create(['name' => 'Default', 'platform' => 0, 'width' => 728, 'height' => 90]);
        }
    }
}
