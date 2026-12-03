<?php

namespace Database\Seeders;

use App\Models\NetworkRpm;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * One row per network in the legacy "ads" table; the report importers store
 * the latest network-wide RPM in these rows (by id).
 */
class NetworkRpmSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            NetworkRpm::ADSENSE => ['adsense 1', 1],
            NetworkRpm::LSM => ['lsm 1', 2],
            NetworkRpm::MOPUB => ['mopub 1', 3],
            NetworkRpm::LIBERTY => ['liberty 1', 4],
        ];

        foreach ($rows as $id => [$name, $providerId]) {
            if (DB::table('ads')->where('id', $id)->exists()) {
                continue;
            }
            DB::table('ads')->insert([
                'id' => $id,
                'name' => $name,
                'user_id' => 1,
                'ad_provider_id' => $providerId,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
