<?php

namespace App\Services\Reporting;

use App\Services\WeightCalculator;

/**
 * Runs every provider report import, then recalculates zone weights.
 * Used by the admin "Refresh" page and `php artisan adserver:refresh-reports`.
 */
class ReportRefresher
{
    public function __construct(
        private LsmReporter $lsm,
        private AdsenseReporter $adsense,
        private LibertyReporter $liberty,
        private WeightCalculator $weights,
    ) {}

    /**
     * @return list<string>
     */
    public function run(): array
    {
        $log = [
            ...$this->lsm->run(),
            ...$this->adsense->run(),
            ...$this->liberty->run(),
            'MoPub: skipped (MoPub shut down in 2022).',
        ];

        $zones = $this->weights->recalculate();
        $log[] = "Zone weights recalculated for {$zones} zone(s).";

        return $log;
    }
}
