<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Legacy 'ads' table: one row per network holding the latest network-wide RPM (id 1 = AdSense, 2 = LSM, 3 = MoPub, 4 = Liberty).
 */
#[Table('ads')]
#[Fillable(['name', 'user_id', 'ad_provider_id', 'last_rpm', 'active'])]
class NetworkRpm extends Model
{
    public const ADSENSE = 1;

    public const LSM = 2;

    public const MOPUB = 3;

    public const LIBERTY = 4;

    public static function rpm(int $id): float
    {
        return (float) static::query()->whereKey($id)->value('last_rpm');
    }

    public static function record(int $id, float $rpm): void
    {
        static::query()->whereKey($id)->update(['last_rpm' => $rpm, 'updated_at' => now()]);
    }
}
