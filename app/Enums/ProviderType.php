<?php

namespace App\Enums;

use App\Models\Adsense;
use App\Models\CustomAd;
use App\Models\Liberty;
use App\Models\Lsm;
use App\Models\MoPub;
use Illuminate\Database\Eloquent\Model;

/**
 * Every ad provider that can be mapped into an ad zone.
 *
 * The backing value is what is stored in ad_zone_mappings.type (and
 * daily_views.type), so never change an existing value. To add a provider:
 * add a case here, a model using Concerns\BelongsToZone, a controller
 * extending Http\Controllers\Ads\ProviderAdController, a fields partial in
 * resources/views/ads/fields/, a route in routes/web.php and a branch in
 * Services\AdRenderer.
 */
enum ProviderType: string
{
    case Adsense = 'adsense';
    case Lsm = 'lsm';
    case Liberty = 'liberty';
    case Custom = 'other';

    /** MoPub shut down in 2022. Kept only so legacy rows still resolve. */
    case MoPub = 'mopub';

    public function label(): string
    {
        return match ($this) {
            self::Adsense => 'AdSense / AdMob',
            self::Lsm => 'LifeStreet Media',
            self::Liberty => 'Liberty Ad Network',
            self::Custom => 'Custom / Other',
            self::MoPub => 'MoPub (retired)',
        };
    }

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::Adsense => Adsense::class,
            self::Lsm => Lsm::class,
            self::Liberty => Liberty::class,
            self::Custom => CustomAd::class,
            self::MoPub => MoPub::class,
        };
    }

    /**
     * Whether ads of this type may be picked by the serving endpoints.
     */
    public function isServable(): bool
    {
        return $this !== self::MoPub;
    }

    /**
     * Route name prefix of the admin CRUD for this type (null when retired).
     */
    public function routePrefix(): ?string
    {
        return match ($this) {
            self::Adsense => 'ads.adsense',
            self::Lsm => 'ads.lsm',
            self::Liberty => 'ads.liberty',
            self::Custom => 'ads.custom',
            self::MoPub => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function servableValues(): array
    {
        return array_values(array_map(
            fn (self $type) => $type->value,
            array_filter(self::cases(), fn (self $type) => $type->isServable()),
        ));
    }

    /**
     * Morph map used by AdZoneMapping::ad() (type + add_id columns).
     *
     * @return array<string, class-string<Model>>
     */
    public static function morphMap(): array
    {
        $map = [];
        foreach (self::cases() as $type) {
            $map[$type->value] = $type->modelClass();
        }

        return $map;
    }
}
