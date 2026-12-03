<?php

namespace App\Services\Reporting;

use App\Enums\ProviderType;
use App\Models\NetworkRpm;
use App\Services\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pulls today's impressions/cost per country from LifeStreet Media.
 */
class LsmReporter
{
    public function __construct(private Settings $settings, private ReportWriter $writer) {}

    /**
     * @return list<string>
     */
    public function run(): array
    {
        $log = ['LifeStreet Media:'];
        $account = $this->settings->array(Settings::LSM_ACCOUNT);
        $email = $account['email'] ?? null;
        $password = $account['pass'] ?? null;

        if (! $email || ! $password) {
            return [...$log, 'Skipped: LifeStreet login not configured on the dashboard.'];
        }

        try {
            $response = Http::timeout(config('adserver.http_timeout'))
                ->withBasicAuth($email, $password)
                ->asForm()
                ->post(config('adserver.lsm.report_url'), [
                    'data' => json_encode([
                        'measurements' => ['adImps', 'adCost'],
                        'dimensions' => ['Date', 'Country.name'],
                        'date_range' => 'today',
                    ]),
                ]);
            $body = $response->json();
        } catch (Throwable $e) {
            Log::error('LSM report request failed', ['exception' => $e->getMessage()]);

            return [...$log, 'Error contacting LifeStreet (see application log).'];
        }

        if (! is_array($body) || ! array_key_exists('error', $body)) {
            return [...$log, 'Unexpected response from LifeStreet (HTTP '.$response->status().').'];
        }

        if ($body['error'] === true) {
            if (($body['message'] ?? '') !== 'Reporting service returned no data.') {
                return [...$log, 'LifeStreet error: '.(string) ($body['message'] ?? 'unknown')];
            }
            $impressions = 0;
            $income = 0.0;
        } else {
            $impressions = 0;
            $income = 0.0;
            foreach ((array) ($body['data'] ?? []) as $row) {
                $imps = (float) ($row['adImps'] ?? 0);
                $cost = (float) ($row['adCost'] ?? 0);
                $impressions += $imps;
                $income += $cost;
                $this->writer->geographic(
                    ProviderType::Lsm->value,
                    (string) ($row['Country.name'] ?? 'Unknown'),
                    $imps > 0 ? round($cost / $imps * 1000, 3) : 0.0,
                    $cost,
                );
            }
        }

        $rpm = $impressions > 0 ? round($income / $impressions * 1000, 3) : 0.0;

        NetworkRpm::record(NetworkRpm::LSM, $rpm);
        $this->writer->income(ProviderType::Lsm->value, $income);
        $this->writer->rpm(ProviderType::Lsm->value, $rpm);

        return [...$log, sprintf('RPM today: %.3f, earnings today: %.2f', $rpm, $income)];
    }
}
