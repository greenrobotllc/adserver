<?php

namespace App\Services\Rewarded;

use App\Models\RewardedDailyStat;
use Illuminate\Support\Facades\DB;

/**
 * Daily counters per zone and source (source 0 = request with no fill).
 */
class RewardedStats
{
    public const FIELDS = ['requests', 'fills', 'starts', 'completions', 'clicks', 'revenue_micros'];

    public function bump(int $zoneId, int $sourceId, string $field, int $by = 1, ?string $date = null): void
    {
        abort_unless(in_array($field, self::FIELDS, true), 500);

        DB::table('rewarded_daily_stats')->upsert(
            [[
                'date' => $date ?? now('UTC')->toDateString(),
                'rewarded_zone_id' => $zoneId,
                'rewarded_source_id' => $sourceId,
                $field => $by,
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['date', 'rewarded_zone_id', 'rewarded_source_id'],
            [$field => DB::raw("{$field} + {$by}"), 'updated_at' => now()],
        );
    }

    /** Overwrites network-reported numbers (imported from the Liberty report). */
    public function set(int $zoneId, int $sourceId, string $date, array $values): void
    {
        $values = array_intersect_key($values, array_flip(['starts', 'completions', 'clicks', 'revenue_micros']));
        RewardedDailyStat::query()->updateOrCreate(
            ['date' => $date, 'rewarded_zone_id' => $zoneId, 'rewarded_source_id' => $sourceId],
            array_map('intval', $values),
        );
    }

    /**
     * Measured eCPM (micros per 1000 fills) over the last $days days, or null
     * when there is too little data to trust.
     *
     * @return array<int, int> source id => eCPM micros
     */
    public function ecpmBySource(int $zoneId, int $days = 7, int $minFills = 100): array
    {
        return RewardedDailyStat::query()
            ->where('rewarded_zone_id', $zoneId)
            ->where('rewarded_source_id', '>', 0)
            ->where('date', '>=', now('UTC')->subDays($days)->toDateString())
            ->groupBy('rewarded_source_id')
            ->selectRaw('rewarded_source_id, SUM(fills) AS fills, SUM(revenue_micros) AS revenue')
            ->get()
            ->filter(fn ($row) => (int) $row->fills >= $minFills)
            ->mapWithKeys(fn ($row) => [(int) $row->rewarded_source_id => intdiv((int) $row->revenue * 1000, max(1, (int) $row->fills))])
            ->all();
    }
}
