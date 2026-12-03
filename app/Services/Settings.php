<?php

namespace App\Services;

use App\Models\ProviderSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Application settings stored in the legacy "adprovider" table.
 *
 * New values are JSON encoded and encrypted with APP_KEY ("enc:" prefix).
 * Legacy rows (plain strings, PHP-serialized arrays, JSON strings) are still
 * readable; they are re-encrypted the next time they are saved.
 */
class Settings
{
    public const TIMEZONE = 'timezone';

    public const ADSENSE_ACCOUNT = 'adsense';

    public const LSM_ACCOUNT = 'lsm';

    public const LIBERTY_ACCOUNT = 'liberty';

    public const GOOGLE_CLIENT_SECRETS = 'google_client_secrets';

    public const GOOGLE_TOKEN = 'adsense_access_token';

    public const API_TOKEN_HASH = 'api_token_hash';

    /** Liberty ad network connection: ['url' => …, 'api_key' => …] */
    public const ADNETWORK_CONNECTION = 'adnetwork_connection';

    private const PREFIX = 'enc:';

    public function get(string $key, mixed $default = null): mixed
    {
        $raw = Cache::rememberForever($this->cacheKey($key), function () use ($key) {
            return ProviderSetting::query()
                ->where('type', $key)
                ->orderByDesc('id')
                ->value('config') ?? ''; // cache misses too
        });

        if ($raw === null || $raw === '') {
            return $default;
        }

        return $this->decode($key, (string) $raw) ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        $setting = ProviderSetting::query()->where('type', $key)->orderByDesc('id')->first()
            ?? new ProviderSetting(['type' => $key, 'user_id' => Auth::id() ?? 0]);

        $setting->config = self::PREFIX.Crypt::encryptString(json_encode($value, JSON_THROW_ON_ERROR));
        $setting->save();

        Cache::forget($this->cacheKey($key));
    }

    public function forget(string $key): void
    {
        ProviderSetting::query()->where('type', $key)->delete();
        Cache::forget($this->cacheKey($key));
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /**
     * The admin's configured timezone, or the app default when unset/invalid.
     */
    public function timezone(): string
    {
        $tz = $this->get(self::TIMEZONE);

        return is_string($tz) && in_array($tz, timezone_identifiers_list(), true)
            ? $tz
            : (string) config('app.timezone', 'UTC');
    }

    /**
     * @return array<string, mixed>
     */
    public function array(string $key): array
    {
        $value = $this->get($key);

        return is_array($value) ? $value : [];
    }

    private function decode(string $key, string $raw): mixed
    {
        if (str_starts_with($raw, self::PREFIX)) {
            try {
                return json_decode(Crypt::decryptString(substr($raw, strlen(self::PREFIX))), true, 512, JSON_THROW_ON_ERROR);
            } catch (DecryptException|\JsonException $e) {
                Log::warning('Unable to decrypt setting; was APP_KEY rotated?', ['key' => $key]);

                return null;
            }
        }

        // Legacy: PHP serialized arrays (never allow object instantiation).
        if (preg_match('/^a:\d+:\{/', $raw)) {
            $value = @unserialize($raw, ['allowed_classes' => false]);

            return is_array($value) ? $value : null;
        }

        // Legacy: JSON (e.g. the old Google token).
        if (str_starts_with($raw, '{') || str_starts_with($raw, '[')) {
            $value = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $value;
            }
        }

        return $raw;
    }

    private function cacheKey(string $key): string
    {
        return 'adserver.setting.'.$key;
    }
}
