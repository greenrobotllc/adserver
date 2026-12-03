<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Legacy ad_providers reference rows.
 */
class AdProvidersTableSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([1 => 'google', 2 => 'lifestreet', 3 => 'test', 4 => 'mopub', 5 => 'liberty'] as $id => $name) {
            DB::table('ad_providers')->updateOrInsert(['id' => $id], ['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
