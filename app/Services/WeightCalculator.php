<?php

namespace App\Services;

use App\Enums\ProviderType;
use App\Models\Adsense;
use App\Models\AdZone;
use App\Models\AdZoneMapping;
use App\Models\CustomAd;
use App\Models\Liberty;
use App\Models\LibertyZoneReport;
use App\Models\NetworkRpm;
use App\Models\ZoneReport;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes ad_zone_mappings.weight from each ad's latest known RPM:
 * weight = (rpm + 0.001) / sum(rpm + 0.001) over the zone's servable ads,
 * so higher-earning ads are served proportionally more often.
 */
class WeightCalculator
{
    private const EPSILON = 0.001;

    /**
     * @return int number of zones updated
     */
    public function recalculate(): int
    {
        $zones = AdZone::with('servableMappings.ad')->get();

        DB::transaction(function () use ($zones) {
            foreach ($zones as $zone) {
                $this->recalculateZone($zone);
            }
        });

        return $zones->count();
    }

    public function recalculateZone(AdZone $zone): void
    {
        $mappings = $zone->servableMappings;
        if ($mappings->isEmpty()) {
            return;
        }

        $scores = $mappings->mapWithKeys(fn (AdZoneMapping $m) => [$m->id => $this->rpmFor($m) + self::EPSILON]);
        $total = $scores->sum();

        foreach ($mappings as $mapping) {
            $mapping->weight = round($scores[$mapping->id] / $total, 3);
            $mapping->save();
        }
    }

    public function rpmFor(AdZoneMapping $mapping): float
    {
        $ad = $mapping->ad;

        return max(0.0, match ($mapping->providerType()) {
            ProviderType::Adsense => $ad instanceof Adsense ? $this->adsenseRpm($ad) : 0.0,
            ProviderType::Liberty => $ad instanceof Liberty ? $this->libertyRpm($ad) : 0.0,
            ProviderType::Lsm => NetworkRpm::rpm(NetworkRpm::LSM),
            ProviderType::Custom => $ad instanceof CustomAd ? (float) $ad->rpm : 0.0,
            default => 0.0,
        });
    }

    private function adsenseRpm(Adsense $ad): float
    {
        $unitId = $ad->adsenseUnit()->value('adsense_id');

        return $unitId === null ? 0.0 : (float) ZoneReport::query()
            ->where('adunit_id', $unitId)
            ->orderByDesc('date')
            ->value('rpm');
    }

    private function libertyRpm(Liberty $ad): float
    {
        $unitId = $ad->libertyUnit()->value('unit_id');

        return $unitId === null ? 0.0 : (float) LibertyZoneReport::query()
            ->where('adunit_id', $unitId)
            ->orderByDesc('date')
            ->value('rpm');
    }
}
