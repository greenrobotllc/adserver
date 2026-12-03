<?php

namespace App\Services\Reporting;

use App\Services\Settings;
use Google\Client;
use Google\Service\Adsense;

/**
 * Builds Google API clients for the AdSense Management API v2 using the
 * OAuth client secrets and token stored (encrypted) in Settings.
 */
class GoogleClientFactory
{
    public const ADMOB_SCOPES = [
        'https://www.googleapis.com/auth/admob.readonly',
        'https://www.googleapis.com/auth/admob.report',
    ];

    public function __construct(private Settings $settings) {}

    /** True when the stored Google token was granted the AdMob scopes (older connections were AdSense only). */
    public function hasAdmobScope(): bool
    {
        $scope = (string) ($this->settings->array(Settings::GOOGLE_TOKEN)['scope'] ?? '');

        return str_contains($scope, 'admob.readonly') && str_contains($scope, 'admob.report');
    }

    public function isConfigured(): bool
    {
        return $this->settings->array(Settings::GOOGLE_CLIENT_SECRETS) !== [];
    }

    public function hasToken(): bool
    {
        return $this->settings->array(Settings::GOOGLE_TOKEN) !== [];
    }

    public function redirectUri(): string
    {
        return config('adserver.google.redirect_uri') ?: url('/refresh');
    }

    /**
     * A client configured with the OAuth app (no user token).
     */
    public function make(): ?Client
    {
        $secrets = $this->settings->array(Settings::GOOGLE_CLIENT_SECRETS);
        if ($secrets === []) {
            return null;
        }

        $client = new Client;
        $client->setApplicationName(config('app.name'));
        $client->setAuthConfig($secrets);
        $client->setRedirectUri($this->redirectUri());
        $client->addScope(Adsense::ADSENSE_READONLY);
        // AdMob: list apps/ad units and read earnings (rewarded units in rewarded zones).
        $client->addScope(self::ADMOB_SCOPES);
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);

        return $client;
    }

    /**
     * A client carrying the stored user token, refreshed (and re-saved) when
     * expired. Null when not configured or not connected.
     */
    public function authorized(): ?Client
    {
        $client = $this->make();
        $token = $this->settings->array(Settings::GOOGLE_TOKEN);

        if ($client === null || $token === []) {
            return null;
        }

        $client->setAccessToken($token);

        if ($client->isAccessTokenExpired()) {
            $refreshToken = $client->getRefreshToken();
            if (! $refreshToken) {
                return null;
            }

            $new = $client->fetchAccessTokenWithRefreshToken($refreshToken);
            if (isset($new['error'])) {
                return null;
            }

            $this->storeToken($client->getAccessToken());
        }

        return $client;
    }

    /**
     * @param  array<string, mixed>  $token
     */
    public function storeToken(array $token): void
    {
        // Google only returns the refresh token on first consent: keep it.
        if (empty($token['refresh_token'])) {
            $previous = $this->settings->array(Settings::GOOGLE_TOKEN);
            if (! empty($previous['refresh_token'])) {
                $token['refresh_token'] = $previous['refresh_token'];
            }
        }

        $this->settings->put(Settings::GOOGLE_TOKEN, $token);
    }

    public function forgetToken(): void
    {
        $this->settings->forget(Settings::GOOGLE_TOKEN);
    }
}
