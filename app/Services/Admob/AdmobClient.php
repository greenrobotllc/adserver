<?php

namespace App\Services\Admob;

use App\Services\Reporting\GoogleClientFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google AdMob API v1 (read-only): the publisher account, its apps, its ad
 * units and per-unit earnings. Uses the Google sign-in shared with AdSense.
 *
 * The AdMob API cannot create apps or ad units; those are made in the AdMob
 * console and imported here.
 */
class AdmobClient
{
    public const BASE = 'https://admob.googleapis.com/v1/';

    public function __construct(private readonly GoogleClientFactory $google) {}

    public function ready(): bool
    {
        return $this->google->hasToken() && $this->google->hasAdmobScope();
    }

    /** @return string|null "accounts/pub-…" of the first (normally only) account */
    public function account(): ?string
    {
        return $this->http()->get('accounts')->throw()->json('account.0.name');
    }

    /**
     * Rewarded ad units with their app, newest API shape flattened.
     *
     * @return list<array{unit_id: string, name: string, format: string, app_id: string, app_name: string, platform: string}>
     */
    public function rewardedUnits(string $account): array
    {
        $apps = collect($this->paged($account.'/apps', 'apps'))->keyBy('appId');

        return collect($this->paged($account.'/adUnits', 'adUnits'))
            ->filter(fn ($u) => in_array($u['adFormat'] ?? '', ['REWARDED', 'REWARDED_INTERSTITIAL'], true))
            ->map(function ($u) use ($apps) {
                $app = $apps->get($u['appId'] ?? '', []);

                return [
                    'unit_id' => (string) $u['adUnitId'],
                    'name' => (string) ($u['displayName'] ?? $u['adUnitId']),
                    'format' => (string) $u['adFormat'],
                    'app_id' => (string) ($u['appId'] ?? ''),
                    'app_name' => (string) ($app['linkedAppInfo']['displayName'] ?? $app['manualAppInfo']['displayName'] ?? $u['appId'] ?? ''),
                    'platform' => strtolower((string) ($app['platform'] ?? '')), // ios | android
                ];
            })->values()->all();
    }

    /**
     * Earnings and impressions per rewarded ad unit for one day.
     *
     * @return array<string, array{impressions: int, revenue_micros: int}> keyed by ad unit id
     */
    public function rewardedEarnings(string $account, string $date): array
    {
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        $day = ['year' => $y, 'month' => $m, 'day' => $d];
        $rows = $this->http()->post($account.'/networkReport:generate', ['reportSpec' => [
            'dateRange' => ['startDate' => $day, 'endDate' => $day],
            'dimensions' => ['AD_UNIT'],
            // Stored as USD micros like every other source, whatever the account's currency.
            'localizationSettings' => ['currencyCode' => 'USD'],
            'metrics' => ['ESTIMATED_EARNINGS', 'IMPRESSIONS'],
            'dimensionFilters' => [['dimension' => 'FORMAT', 'matchesAny' => ['values' => ['REWARDED']]]],
        ]])->throw()->json();

        $out = [];
        foreach ((array) $rows as $chunk) {
            $row = $chunk['row'] ?? null;
            $unit = $row['dimensionValues']['AD_UNIT']['value'] ?? null;
            if (! $unit) {
                continue;
            }
            $out[$unit] = [
                'impressions' => (int) ($row['metricValues']['IMPRESSIONS']['integerValue'] ?? 0),
                'revenue_micros' => (int) ($row['metricValues']['ESTIMATED_EARNINGS']['microsValue'] ?? 0),
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function paged(string $path, string $key): array
    {
        $items = [];
        $token = null;
        do {
            $page = $this->http()->get($path, array_filter(['pageSize' => 1000, 'pageToken' => $token]))->throw()->json();
            $items = [...$items, ...((array) ($page[$key] ?? []))];
            $token = $page['nextPageToken'] ?? null;
        } while ($token);

        return $items;
    }

    private function http(): PendingRequest
    {
        $client = $this->google->authorized();
        $token = $client?->getAccessToken()['access_token'] ?? null;
        if (! $token) {
            throw new RuntimeException('Google account not connected (or the AdMob permission was not granted).');
        }

        return Http::baseUrl(self::BASE)->withToken($token)->acceptJson()->asJson()->timeout(30);
    }
}
