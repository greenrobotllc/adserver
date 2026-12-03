<?php

namespace App\Models\Concerns;

use App\Enums\ProviderType;
use App\Models\AdZone;
use App\Models\AdZoneMapping;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Shared behaviour of provider ad models (adsenses, l_s_ms, liberties,
 * custom_adds, ...). Each ad is mapped to exactly one zone through a row in
 * ad_zone_mappings (type = ProviderType value, add_id = ad id).
 */
trait BelongsToZone
{
    abstract public static function providerType(): ProviderType;

    /**
     * @return MorphOne<AdZoneMapping, $this>
     */
    public function mapping(): MorphOne
    {
        return $this->morphOne(AdZoneMapping::class, 'ad', 'type', 'add_id');
    }

    public function assignedZone(): ?AdZone
    {
        return $this->mapping?->zone;
    }

    /**
     * Remove the zone mapping together with the ad.
     */
    protected static function bootBelongsToZone(): void
    {
        static::deleting(function (self $ad) {
            $ad->mapping()->delete();
        });
    }
}
