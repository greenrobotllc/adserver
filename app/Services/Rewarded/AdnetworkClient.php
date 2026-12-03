<?php

namespace App\Services\Rewarded;

use App\Services\Settings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Server-to-server client for the Liberty ad network (PROTOCOL.md §8).
 *
 * The one connection to the network, used for rewarded mediation, unit
 * lists, rewarded stats and the banner RPM report. Details come from the
 * admin "Liberty Network" page, falling back to ADNETWORK_URL /
 * ADNETWORK_API_KEY (and to the key saved by older versions on the dashboard). ADNETWORK_INTERNAL_URL
 * (e.g. http://adnetwork:8080 inside the docker stack) skips the public
 * round trip; the network still builds its public URLs from its APP_URL.
 */
class AdnetworkClient
{
    public function __construct(private readonly Settings $settings) {}

    public function publicUrl(): ?string
    {
        $connection = $this->settings->array(Settings::ADNETWORK_CONNECTION);
        if (! empty($connection['disconnected'])) {
            return null; // an explicit Disconnect also overrides ADNETWORK_URL
        }

        return rtrim((string) (($connection['url'] ?? null) ?: config('adserver.adnetwork_url')), '/') ?: null;
    }

    /**
     * Where to send server-to-server calls for a network: ADNETWORK_INTERNAL_URL,
     * but only for the network it belongs to (ADNETWORK_URL); otherwise the public URL.
     */
    public function baseUrlFor(string $publicUrl): string
    {
        $internal = config('adserver.adnetwork_internal_url');
        $configured = rtrim((string) config('adserver.adnetwork_url'), '/');

        return rtrim($internal && $configured !== '' && rtrim($publicUrl, '/') === $configured ? $internal : $publicUrl, '/');
    }

    /** Network URLs this adserver may connect to: https, or http on a local development host. */
    public static function isAllowedNetworkUrl(string $url): bool
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if ($host === '' || isset($parts['user'])) {
            return false;
        }

        return $scheme === 'https' || ($scheme === 'http' && (
            in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.test')
        ));
    }

    public function apiKey(): ?string
    {
        $connection = $this->settings->array(Settings::ADNETWORK_CONNECTION);
        if (! empty($connection['disconnected'])) {
            return null;
        }
        $key = $connection['api_key'] ?? null;
        $legacy = $this->settings->array(Settings::LIBERTY_ACCOUNT)['liberty_key'] ?? null;

        return ($key ?: config('adserver.adnetwork_api_key') ?: $legacy) ?: null;
    }

    public function configured(): bool
    {
        return $this->publicUrl() !== null && $this->apiKey() !== null;
    }

    /**
     * Asks the network for a rewarded ad. Null on no fill, timeout or any error:
     * the waterfall simply moves on.
     *
     * @param  array<string, mixed>  $context  device_id, platform, client_ip, user_agent, …
     * @return array<string, mixed>|null the protocol's "ad" object
     */
    public function rewardedAd(string $unitKey, array $context): ?array
    {
        if (! $this->configured() || ! preg_match('/^ru_[a-z0-9]{8,40}$/', $unitKey)) {
            return null;
        }

        try {
            $response = $this->request((float) config('adserver.rewarded.network_timeout', 1.5))
                ->post('/api/v1/mediation/rewarded/'.$unitKey.'/ad', $context);
        } catch (Throwable $e) {
            Log::info('Liberty rewarded request failed', ['unit' => $unitKey, 'error' => $e->getMessage()]);

            return null;
        }

        if ($response->status() !== 200) {
            if (! in_array($response->status(), [204, 429], true)) {
                Log::warning('Liberty rewarded request rejected', ['unit' => $unitKey, 'status' => $response->status()]);
            }

            return null;
        }

        $ad = $response->json('ad');
        if ($response->json('source') !== 'server' || ! is_array($ad) || ! $this->validAd($ad)) {
            Log::warning('Liberty rewarded response malformed', ['unit' => $unitKey]);

            return null;
        }

        return $ad;
    }

    /**
     * The publisher's ad units on the network, for pick lists.
     *
     * @return list<array{key: string, name: string, format: string, site?: string, platform?: string}>
     */
    public function units(): array
    {
        $response = $this->request((float) config('adserver.http_timeout', 30))->get('/api/v1/publisher/units');
        $response->throw();

        return array_values(array_filter((array) $response->json('units'), 'is_array'));
    }

    /**
     * Connection health for the admin UI, cached for a minute.
     *
     * @return array{configured: bool, ok: bool, url: ?string, units: list<array<string, mixed>>, error: ?string}
     */
    public function status(bool $fresh = false): array
    {
        $base = ['configured' => $this->configured(), 'ok' => false, 'url' => $this->publicUrl(), 'units' => [], 'error' => null];
        if (! $base['configured']) {
            return $base;
        }
        $cacheKey = 'adnetwork.status.'.sha1($this->publicUrl().'|'.$this->apiKey());
        if ($fresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 60, function () use ($base) {
            try {
                return ['ok' => true, 'units' => $this->unitsQuick()] + $base;
            } catch (Throwable $e) {
                $message = $e instanceof RequestException && $e->response->status() === 401
                    ? 'The network rejected the API key.'
                    : 'Could not reach the network: '.$e->getMessage();

                return ['error' => $message] + $base;
            }
        });
    }

    /** @return list<array<string, mixed>> */
    private function unitsQuick(): array
    {
        $response = $this->request(5)->get('/api/v1/publisher/units');
        $response->throw();

        return array_values(array_filter((array) $response->json('units'), 'is_array'));
    }

    /** @return array{publisher: array{name: string, email: string}, platforms: array<string, string>} */
    public function me(): array
    {
        return $this->request(10)->get('/api/v1/publisher/me')->throw()->json();
    }

    /** @return list<array<string, mixed>> the publisher's apps/sites with their units */
    public function sites(): array
    {
        return array_values((array) $this->request(10)->get('/api/v1/publisher/sites')->throw()->json('sites'));
    }

    /** @return array<string, mixed> the created app/site */
    public function createSite(string $name, string $url, string $platform): array
    {
        return (array) $this->request(15)->post('/api/v1/publisher/sites', compact('name', 'url', 'platform'))->throw()->json('site');
    }

    /**
     * @param  array<string, mixed>  $reward  reward_type, reward_amount, rewards_per_device_per_day
     * @return array<string, mixed> the created unit (key ru_…)
     */
    public function createRewardedUnit(string $siteId, string $name, array $reward): array
    {
        return (array) $this->request(15)
            ->post('/api/v1/publisher/sites/'.rawurlencode($siteId).'/units', ['name' => $name, 'format' => 'rewarded'] + $reward)
            ->throw()->json('unit');
    }

    /** Asks the network to revoke this adserver's token. True when the network confirmed it. */
    public function revokeToken(): bool
    {
        try {
            return $this->request(5)->delete('/api/v1/connect/token')->successful();
        } catch (Throwable) {
            return false;
        }
    }

    /** The legacy per-widget banner report (CSV) for one day. */
    public function bannerReportCsv(string $date): string
    {
        $response = $this->request((float) config('adserver.http_timeout', 30))
            ->accept('text/csv')
            ->get('/api/publisher_reports', ['date' => $date]);
        $response->throw();

        return $response->body();
    }

    /**
     * Per-unit stats for one day (UTC).
     *
     * @return list<array<string, mixed>>
     */
    public function report(string $date): array
    {
        $response = $this->request((float) config('adserver.http_timeout', 30))
            ->get('/api/v1/publisher/report', ['date' => $date]);
        $response->throw();

        return array_values(array_filter((array) $response->json('units'), 'is_array'));
    }

    private function request(float $timeout): PendingRequest
    {
        $base = $this->baseUrlFor((string) $this->publicUrl());

        return Http::baseUrl($base)
            ->withToken((string) $this->apiKey())
            ->acceptJson()
            ->asJson()
            ->connectTimeout(min($timeout, 2))
            ->timeout($timeout)
            ->withUserAgent('GreenRobot-Adserver/2');
    }

    /** @param array<string, mixed> $ad */
    private function validAd(array $ad): bool
    {
        foreach (['media_url', 'click_url', 'start_url', 'complete_url'] as $key) {
            if (! is_string($ad[$key] ?? null) || ! SafeUrl::isAllowed($ad[$key])) {
                return false;
            }
        }

        return isset($ad['id'], $ad['format'], $ad['min_view_seconds'], $ad['duration_seconds'], $ad['reward']);
    }
}
