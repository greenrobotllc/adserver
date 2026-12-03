<?php

namespace App\Services\Rewarded;

use App\Models\RewardedSource;
use App\Models\RewardedZone;
use Random\Randomizer;

/**
 * Orders a zone's enabled sources: by priority (lower first) with a weighted
 * shuffle inside each priority, or, for auto-ordered zones, by eCPM (measured
 * over the last week, else the source's floor) with priority as tie-break.
 */
class Waterfall
{
    public function __construct(private readonly RewardedStats $stats, private ?Randomizer $random = null)
    {
        $this->random ??= new Randomizer;
    }

    /**
     * @param  iterable<RewardedSource>  $sources
     * @return list<RewardedSource>
     */
    public function order(RewardedZone $zone, iterable $sources): array
    {
        $sources = array_values(array_filter(
            is_array($sources) ? $sources : iterator_to_array($sources, false),
            fn (RewardedSource $s) => $s->enabled,
        ));

        // Weighted random key per source (Efraimidis–Spirakis): larger weight, earlier.
        $keys = [];
        foreach ($sources as $s) {
            $u = max($this->random->nextFloat(), PHP_FLOAT_EPSILON);
            $keys[$s->id] = $u ** (1 / max(1, $s->weight));
        }

        $ecpm = $zone->auto_order ? $this->stats->ecpmBySource($zone->id) : [];

        usort($sources, function (RewardedSource $a, RewardedSource $b) use ($zone, $ecpm, $keys) {
            if ($zone->auto_order) {
                $byEcpm = ($ecpm[$b->id] ?? $b->floor_ecpm_micros) <=> ($ecpm[$a->id] ?? $a->floor_ecpm_micros);
                if ($byEcpm !== 0) {
                    return $byEcpm;
                }
            }

            return [$a->priority, $keys[$b->id]] <=> [$b->priority, $keys[$a->id]];
        });

        return $sources;
    }
}
