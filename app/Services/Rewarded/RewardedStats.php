<?php

namespace App\Services\Rewarded;

use App\Models\RewardedDailyStat;
use App\Models\RewardedSource;
use Illuminate\Support\Facades\DB;

/**
 * Daily counters per zone and source (source 0 = request with no fill).
 */
class RewardedStats
{
    public const FIELDS = ['requests', 'fills', 'starts', 'completions', 'clicks', 'revenue_micros', 'exchange_fills', 'credits_earned_micros'];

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
        $values = array_intersect_key($values, array_flip(['starts', 'completions', 'clicks', 'revenue_micros', 'credits_earned_micros']));
        RewardedDailyStat::query()->updateOrCreate(
            ['date' => $date, 'rewarded_zone_id' => $zoneId, 'rewarded_source_id' => $sourceId],
            array_map('intval', $values),
        );
    }

    /**
     * Imports one unit's network-reported numbers for a day. When the same unit
     * is a source in several zones, the totals are split between them in
     * proportion to each source's own fills that day (equally when there are
     * none), so nothing is counted twice.
     *
     * @param  iterable<RewardedSource>  $sources
     * @param  array<string, int>  $totals
     */
    public function setShared(iterable $sources, string $date, array $totals): void
    {
        $sources = collect($sources)->values();
        if ($sources->isEmpty()) {
            return;
        }
        $fills = RewardedDailyStat::query()->where('date', $date)
            ->whereIn('rewarded_source_id', $sources->pluck('id'))
            ->pluck('fills', 'rewarded_source_id');
        $weights = $sources->map(fn ($s) => (int) ($fills[$s->id] ?? 0))->all();
        if (array_sum($weights) === 0) {
            $weights = array_fill(0, count($weights), 1);
        }

        $shares = [];
        foreach ($totals as $field => $total) {
            foreach (self::apportion((int) $total, $weights) as $i => $part) {
                $shares[$i][$field] = $part;
            }
        }
        foreach ($sources as $i => $source) {
            $this->set($source->rewarded_zone_id, $source->id, $date, $shares[$i] ?? []);
        }
    }

    /**
     * Splits an integer total by weights, largest remainders first, so the parts
     * add up to the total exactly.
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    public static function apportion(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $parts = [];
        $remainders = [];
        foreach ($weights as $i => $w) {
            $exact = $sum > 0 ? $total * $w / $sum : 0;
            $parts[$i] = (int) floor($exact);
            $remainders[$i] = $exact - $parts[$i];
        }
        arsort($remainders);
        foreach (array_slice(array_keys($remainders), 0, $total - array_sum($parts)) as $i) {
            $parts[$i]++;
        }
        ksort($parts);

        return array_values($parts);
    }

    /**
     * Measured eCPM (micros per 1000 fills) over the last $days days, or null
     * when there is too little data to trust.
     *
     * @return array<int, int> source id => eCPM micros
     */
    public function ecpmBySource(int $zoneId, int $days = 7, int $minFills = 100): array
    {
        $rows = RewardedDailyStat::query()
            ->where('rewarded_zone_id', $zoneId)
            ->where('rewarded_source_id', '>', 0)
            ->where('date', '>=', now('UTC')->subDays($days)->toDateString())
            ->groupBy('rewarded_source_id')
            ->selectRaw('rewarded_source_id, SUM(fills) AS fills, SUM(exchange_fills) AS exchange_fills, SUM(completions) AS completions, SUM(revenue_micros) AS revenue')
            ->get();
        // Client-SDK sources (AdMob) are measured against the network's own reported
        // impressions: both come from the same report, in the same reporting day.
        $client = RewardedSource::query()->whereIn('id', $rows->pluck('rewarded_source_id'))
            ->whereNotNull('client_network')->pluck('id')->flip();

        return $rows
            ->map(function ($row) use ($client) {
                // Exchange fills earn no money, so only paid fills count.
                $row->base = (int) ($client->has($row->rewarded_source_id) ? $row->completions : $row->fills - $row->exchange_fills);

                return $row;
            })
            ->filter(fn ($row) => $row->base >= $minFills)
            ->mapWithKeys(fn ($row) => [(int) $row->rewarded_source_id => intdiv((int) $row->revenue * 1000, max(1, $row->base))])
            ->all();
    }
}
