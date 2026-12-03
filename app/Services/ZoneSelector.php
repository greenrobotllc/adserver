<?php

namespace App\Services;

use App\Models\AdZone;
use App\Models\AdZoneMapping;
use Illuminate\Support\Collection;
use Random\Randomizer;

/**
 * Weighted random choice of the ad to serve for a zone.
 *
 * Each servable mapping is chosen with probability weight / sum(weights).
 * When every weight is 0 the choice is uniform. Inject a seeded Randomizer
 * (e.g. new Randomizer(new Random\Engine\Mt19937(42))) for deterministic
 * tests.
 */
class ZoneSelector
{
    public function __construct(private ?Randomizer $randomizer = null)
    {
        $this->randomizer ??= new Randomizer;
    }

    /**
     * Pick the mapping to serve for a zone (null when the zone has no
     * servable ads).
     */
    public function pickForZone(AdZone $zone): ?AdZoneMapping
    {
        return $this->pick($zone->servableMappings()->get());
    }

    /**
     * @param  iterable<AdZoneMapping>  $mappings
     */
    public function pick(iterable $mappings): ?AdZoneMapping
    {
        $mappings = Collection::make($mappings)->values();

        if ($mappings->isEmpty()) {
            return null;
        }

        $weights = $mappings->map(fn (AdZoneMapping $m) => max(0.0, (float) $m->weight));
        $total = $weights->sum();

        if ($total <= 0) {
            return $mappings[$this->randomizer->getInt(0, $mappings->count() - 1)];
        }

        $target = $this->randomizer->nextFloat() * $total;
        $cumulative = 0.0;

        foreach ($mappings as $i => $mapping) {
            $cumulative += $weights[$i];
            if ($target < $cumulative) {
                return $mapping;
            }
        }

        // Floating point edge case: return the last positively weighted ad.
        return $mappings->last(fn (AdZoneMapping $m, int $i) => $weights[$i] > 0);
    }
}
