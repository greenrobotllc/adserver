<?php

namespace App\Console\Commands;

use App\Services\Reporting\ReportRefresher;
use App\Services\Settings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('adserver:refresh-reports')]
#[Description('Import RPM/income reports from the ad providers and recalculate zone weights')]
class RefreshReports extends Command
{
    public function handle(ReportRefresher $refresher, Settings $settings): int
    {
        date_default_timezone_set($settings->timezone());
        config(['app.timezone' => $settings->timezone()]);

        foreach ($refresher->run() as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
