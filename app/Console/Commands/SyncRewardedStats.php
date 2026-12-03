<?php

namespace App\Console\Commands;

use App\Enums\RewardedSourceType;
use App\Models\RewardedSource;
use App\Services\Rewarded\AdnetworkClient;
use App\Services\Rewarded\RewardedStats;
use Illuminate\Console\Command;
use Throwable;

/**
 * Imports the Liberty network's per-unit numbers (starts, completions, clicks,
 * revenue) into rewarded_daily_stats for every zone source using that unit.
 */
class SyncRewardedStats extends Command
{
    protected $signature = 'adserver:sync-rewarded {--date= : UTC date (default: today and yesterday)}';

    protected $description = 'Import rewarded stats and revenue from the Liberty ad network';

    public function handle(AdnetworkClient $network, RewardedStats $stats): int
    {
        if (! $network->configured()) {
            $this->info('Liberty network not configured; nothing to sync.');

            return self::SUCCESS;
        }

        $dates = $this->option('date')
            ? [(string) $this->option('date')]
            : [now('UTC')->subDay()->toDateString(), now('UTC')->toDateString()];

        $sources = RewardedSource::query()->where('type', RewardedSourceType::Liberty->value)->get()
            ->groupBy('network_unit_key');

        foreach ($dates as $date) {
            try {
                $rows = $network->report($date);
            } catch (Throwable $e) {
                $this->error("Report for {$date} failed: {$e->getMessage()}");

                return self::FAILURE;
            }
            foreach ($rows as $row) {
                foreach ($sources->get((string) ($row['key'] ?? ''), []) as $source) {
                    $stats->set($source->rewarded_zone_id, $source->id, $date, [
                        'starts' => $row['starts'] ?? 0,
                        'completions' => $row['completions'] ?? 0,
                        'clicks' => $row['clicks'] ?? 0,
                        'revenue_micros' => $row['revenue_micros'] ?? 0,
                    ]);
                }
            }
            $this->info("{$date}: ".count($rows).' unit(s) imported.');
        }

        return self::SUCCESS;
    }
}
