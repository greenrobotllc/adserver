<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * The single API token for the custom-ad RPM update API. Only a SHA-256
 * hash is stored; the plain token is shown once when generated.
 */
class ApiToken
{
    public function __construct(private Settings $settings) {}

    public function exists(): bool
    {
        return is_string($this->settings->get(Settings::API_TOKEN_HASH));
    }

    public function generate(): string
    {
        $token = 'ads_'.Str::random(48);
        $this->settings->put(Settings::API_TOKEN_HASH, hash('sha256', $token));

        return $token;
    }

    public function revoke(): void
    {
        $this->settings->forget(Settings::API_TOKEN_HASH);
    }

    public function check(string $token): bool
    {
        $hash = $this->settings->get(Settings::API_TOKEN_HASH);

        return is_string($hash) && $token !== '' && hash_equals($hash, hash('sha256', $token));
    }
}
