<?php

namespace App\Services\Rewarded;

/**
 * URLs a rewarded ad may point clients at: https, or http on a local
 * development host (matches the SDKs' rule).
 */
final class SafeUrl
{
    public static function isAllowed(string $url): bool
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');

        if ($host === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        if ($scheme === 'https') {
            return true;
        }

        return $scheme === 'http' && (
            in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
            || str_ends_with($host, '.localhost') || str_ends_with($host, '.test')
        );
    }
}
