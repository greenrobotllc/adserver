<?php

namespace App\Console\Commands;

use App\Enums\RewardedSourceType;
use App\Models\RewardedSource;
use App\Services\Admob\AdmobClient;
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

    protected $description = 'Import rewarded stats and revenue from the Liberty ad network and AdMob';

    public function handle(AdnetworkClient $network, AdmobClient $admob, RewardedStats $stats): int
    {
        $dates = $this->option('date')
            ? [(string) $this->option('date')]
            : [now('UTC')->subDay()->toDateString(), now('UTC')->toDateString()];

        $this->syncAdmob($admob, $stats, $dates);

        if (! $network->configured()) {
            $this->info('Liberty network not configured; nothing more to sync.');

            return self::SUCCESS;
        }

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
                $stats->setShared($sources->get((string) ($row['key'] ?? ''), collect()), $date, [
                    'starts' => (int) ($row['starts'] ?? 0),
                    'completions' => (int) ($row['completions'] ?? 0),
                    'clicks' => (int) ($row['clicks'] ?? 0),
                    'revenue_micros' => (int) ($row['revenue_micros'] ?? 0),
                    'credits_earned_micros' => (int) ($row['credits_earned_micros'] ?? 0),
                ]);
            }
            $this->info("{$date}: ".count($rows).' unit(s) imported.');
        }

        return self::SUCCESS;
    }

    /** @param list<string> $dates */
    private function syncAdmob(AdmobClient $admob, RewardedStats $stats, array $dates): void
    {
        $sources = RewardedSource::query()->where('client_network', 'admob')->get()->groupBy('client_unit_id');
        if ($sources->isEmpty() || ! $admob->ready()) {
            return;
        }
        try {
            $account = $admob->account();
            foreach ($dates as $date) {
                // AdMob days follow the AdMob account's reporting time zone, not UTC; the
                // AdMob eCPM is computed from these same rows (see RewardedStats::ecpmBySource).
                foreach ($admob->rewardedEarnings((string) $account, $date) as $unitId => $row) {
                    // One source per AdMob unit (unique index); never split AdMob-day totals by UTC fills.
                    $stats->setShared($sources->get($unitId, collect())->sortBy('id')->take(1), $date, [
                        'completions' => $row['impressions'],
                        'revenue_micros' => $row['revenue_micros'],
                    ]);
                }
            }
            $this->info('AdMob earnings imported.');
        } catch (Throwable $e) {
            $this->warn('AdMob import failed: '.$e->getMessage());
        }
    }
}
