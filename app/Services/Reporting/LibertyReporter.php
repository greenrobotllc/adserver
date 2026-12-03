<?php

namespace App\Services\Reporting;

use App\Enums\ProviderType;
use App\Models\LibertyZone;
use App\Models\LibertyZoneReport;
use App\Models\NetworkRpm;
use App\Services\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use League\Csv\Reader;
use Throwable;

/**
 * Pulls today's per-widget publisher report (CSV) from the Liberty ad
 * network: {ADNETWORK_URL}/api/publisher_reports.
 *
 * CSV columns: date, widget_id, widget_name, site_id, site_name, platform,
 * impressions, clicks, revenue.
 */
class LibertyReporter
{
    public function __construct(private Settings $settings, private ReportWriter $writer) {}

    /**
     * @return list<string>
     */
    public function run(): array
    {
        $log = ['Liberty ad network:'];
        $account = $this->settings->array(Settings::LIBERTY_ACCOUNT);
        $userId = $account['liberty_id'] ?? null;
        $key = $account['liberty_key'] ?? null;
        $base = config('adserver.adnetwork_url');

        if (! $userId || ! $key) {
            return [...$log, 'Skipped: Liberty publisher ID/key not configured on the dashboard.'];
        }
        if (! $base) {
            return [...$log, 'Skipped: ADNETWORK_URL is not configured.'];
        }

        try {
            $response = Http::timeout(config('adserver.http_timeout'))
                ->get($base.'/api/publisher_reports', [
                    'user_id' => $userId,
                    'publisher_api_key' => $key,
                    'date' => now()->toDateString(),
                ])
                ->throw();

            $csv = Reader::fromString($response->body());
            $rows = iterator_to_array($csv->getRecords(), false);
        } catch (Throwable $e) {
            Log::error('Liberty report request failed', ['exception' => $e->getMessage()]);

            return [...$log, 'Error contacting the Liberty ad network (see application log).'];
        }

        $impressions = 0.0;
        $revenue = 0.0;
        $stored = 0;

        foreach (array_slice($rows, 1) as $row) {
            if (count($row) < 9) {
                continue;
            }
            [$date, $widgetId, $widgetName, , $siteName, $platform, $imps, , $rev] = $row;
            $imps = (float) $imps;
            $rev = (float) $rev;

            LibertyZone::query()->firstOrCreate(
                ['unit_id' => $widgetId],
                ['name' => $widgetName, 'app' => $siteName, 'platform' => $platform],
            );
            LibertyZoneReport::query()->updateOrCreate(
                ['adunit_id' => $widgetId, 'date' => $date],
                [
                    'revenue' => $rev,
                    'rpm' => $imps > 0 ? $rev / $imps * 1000 : 0,
                    'adunit_name' => $widgetName,
                    'platform' => $platform,
                    'app' => $siteName,
                ],
            );

            $impressions += $imps;
            $revenue += $rev;
            $stored++;
        }

        $rpm = $impressions > 0 ? round($revenue / $impressions * 1000, 3) : 0.0;
        NetworkRpm::record(NetworkRpm::LIBERTY, $rpm);
        $this->writer->income(ProviderType::Liberty->value, $revenue);
        $this->writer->rpm(ProviderType::Liberty->value, $rpm);

        return [...$log, "Widget reports stored: {$stored}", sprintf('RPM today: %.3f, earnings today: %.2f', $rpm, $revenue)];
    }
}
