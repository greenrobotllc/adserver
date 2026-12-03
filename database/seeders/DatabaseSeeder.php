<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Reference data only. No user is created: run
 * `php artisan adserver:make-admin you@example.com` instead.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdProvidersTableSeeder::class,
            NetworkRpmSeeder::class,
            AdZoneSeeder::class,
            DemoSeeder::class, // local only
        ]);
    }
}
