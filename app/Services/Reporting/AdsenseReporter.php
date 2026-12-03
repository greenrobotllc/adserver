<?php

namespace App\Services\Reporting;

use App\Enums\ProviderType;
use App\Models\AdsenseZone;
use App\Models\NetworkRpm;
use App\Models\ZoneReport;
use App\Services\Settings;
use Google\Service\Adsense;
use Google\Service\Adsense\ReportResult;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pulls ad units, per-unit RPM (yesterday) and per-country RPM/earnings
 * (today) from the AdSense Management API v2.
 */
class AdsenseReporter
{
    public function __construct(
        private Settings $settings,
        private GoogleClientFactory $clients,
        private ReportWriter $writer,
    ) {}

    /**
     * @return list<string> human readable log lines
     */
    public function run(): array
    {
        $log = ['AdSense:'];
        $account = $this->accountName();

        if ($account === null) {
            return [...$log, 'Skipped: no AdSense publisher ID configured on the dashboard.'];
        }
        if (! $this->clients->isConfigured()) {
            return [...$log, 'Skipped: Google OAuth client is not configured (Settings > Google API).'];
        }

        try {
            $client = $this->clients->authorized();
        } catch (Throwable $e) {
            Log::error('AdSense token refresh failed', ['exception' => $e->getMessage()]);
            $client = null;
        }

        if ($client === null) {
            return [...$log, 'Skipped: not connected to Google. Use "Connect Google account" on the Refresh page.'];
        }

        $service = new Adsense($client);

        try {
            $log[] = 'Ad units synced: '.$this->syncAdUnits($service, $account);
            $log[] = 'Ad unit reports stored: '.$this->storeUnitReport($service, $account);
            [$rpm, $income] = $this->storeCountryReport($service, $account);

            NetworkRpm::record(NetworkRpm::ADSENSE, $rpm);
            $this->writer->income(ProviderType::Adsense->value, $income);
            $this->writer->rpm(ProviderType::Adsense->value, $rpm);
            $log[] = sprintf('RPM today: %.3f, earnings today: %.2f', $rpm, $income);
        } catch (Throwable $e) {
            Log::error('AdSense report refresh failed', ['exception' => $e]);
            $log[] = 'Error talking to the AdSense API (see application log).';
        }

        return $log;
    }

    /**
     * "pub-123" or "accounts/pub-123" -> "accounts/pub-123".
     */
    public function accountName(): ?string
    {
        $id = trim((string) $this->settings->get(Settings::ADSENSE_ACCOUNT, ''));

        if ($id === '') {
            return null;
        }

        return str_starts_with($id, 'accounts/') ? $id : 'accounts/'.$id;
    }

    private function syncAdUnits(Adsense $service, string $account): int
    {
        $count = 0;
        foreach ($service->accounts_adclients->listAccountsAdclients($account)->getAdClients() ?? [] as $adClient) {
            $pageToken = null;
            do {
                $params = array_filter(['pageSize' => 500, 'pageToken' => $pageToken]);
                $response = $service->accounts_adclients_adunits->listAccountsAdclientsAdunits($adClient->getName(), $params);

                foreach ($response->getAdUnits() ?? [] as $unit) {
                    AdsenseZone::query()->updateOrCreate(
                        ['adsense_id' => $unit->getReportingDimensionId()],
                        ['name' => $unit->getDisplayName()],
                    );
                    $count++;
                }

                $pageToken = $response->getNextPageToken();
            } while ($pageToken);
        }

        return $count;
    }

    private function storeUnitReport(Adsense $service, string $account): int
    {
        $date = now()->subDay()->toDateString();
        $report = $service->accounts_reports->generate($account, [
            'dateRange' => 'YESTERDAY',
            'dimensions' => ['AD_UNIT_ID', 'AD_UNIT_NAME'],
            'metrics' => ['AD_REQUESTS_RPM', 'ESTIMATED_EARNINGS'],
        ]);

        $rows = $this->rows($report);
        foreach ($rows as [$unitId, $unitName, $rpm, $earnings]) {
            ZoneReport::query()->updateOrCreate(
                ['adunit_id' => $unitId, 'date' => $date],
                ['adunit_name' => $unitName, 'rpm' => (float) $rpm, 'revenue' => (float) $earnings],
            );
        }

        return count($rows);
    }

    /**
     * @return array{0: float, 1: float} [rpm, earnings] totals for today
     */
    private function storeCountryReport(Adsense $service, string $account): array
    {
        $report = $service->accounts_reports->generate($account, [
            'dateRange' => 'TODAY',
            'dimensions' => ['COUNTRY_NAME'],
            'metrics' => ['AD_REQUESTS_RPM', 'ESTIMATED_EARNINGS'],
        ]);

        foreach ($this->rows($report) as [$country, $rpm, $earnings]) {
            $this->writer->geographic(ProviderType::Adsense->value, (string) $country, (float) $rpm, (float) $earnings);
        }

        $totals = $report->getTotals()?->getCells() ?? [];

        return [(float) ($totals[1]?->getValue() ?? 0), (float) ($totals[2]?->getValue() ?? 0)];
    }

    /**
     * @return list<list<string|null>>
     */
    private function rows(ReportResult $report): array
    {
        $rows = [];
        foreach ($report->getRows() ?? [] as $row) {
            $rows[] = array_map(fn ($cell) => $cell->getValue(), $row->getCells() ?? []);
        }

        return $rows;
    }
}
