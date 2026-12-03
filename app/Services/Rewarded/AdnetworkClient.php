<?php

namespace App\Services\Rewarded;

use App\Services\Settings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Server-to-server client for the Liberty ad network (PROTOCOL.md §8).
 *
 * Connection details come from the admin "Liberty network" settings page,
 * falling back to ADNETWORK_URL / ADNETWORK_API_KEY. ADNETWORK_INTERNAL_URL
 * (e.g. http://adnetwork:8080 inside the docker stack) skips the public
 * round trip; the network still builds its public URLs from its APP_URL.
 */
class AdnetworkClient
{
    public function __construct(private readonly Settings $settings) {}

    public function publicUrl(): ?string
    {
        $url = $this->settings->array(Settings::ADNETWORK_CONNECTION)['url'] ?? null;

        return rtrim((string) ($url ?: config('adserver.adnetwork_url')), '/') ?: null;
    }

    public function apiKey(): ?string
    {
        $key = $this->settings->array(Settings::ADNETWORK_CONNECTION)['api_key'] ?? null;

        return ($key ?: config('adserver.adnetwork_api_key')) ?: null;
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
        $base = rtrim((string) (config('adserver.adnetwork_internal_url') ?: $this->publicUrl()), '/');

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
