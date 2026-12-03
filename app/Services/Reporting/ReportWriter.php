<?php

namespace App\Services\Reporting;

use App\Models\GeographicReport;
use App\Models\IncomeReport;
use App\Models\RpmReport;

/**
 * Upserts the per-day report rows shared by all providers.
 */
class ReportWriter
{
    public function income(string $type, float $income, ?string $date = null): void
    {
        IncomeReport::query()->updateOrCreate(
            ['type' => $type, 'date' => $date ?? now()->toDateString()],
            ['income' => $income],
        );
    }

    public function rpm(string $type, float $rpm, ?string $date = null): void
    {
        RpmReport::query()->updateOrCreate(
            ['type' => $type, 'date' => $date ?? now()->toDateString()],
            ['rpm' => $rpm],
        );
    }

    public function geographic(string $type, string $country, float $rpm, float $earnings, ?string $date = null): void
    {
        GeographicReport::query()->updateOrCreate(
            ['type' => $type, 'date' => $date ?? now()->toDateString(), 'country' => $country],
            ['impressions' => $rpm, 'cost' => $earnings],
        );
    }
}
