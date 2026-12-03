<?php

namespace App\Services\Rewarded;

/**
 * Receipts and server-side-verification callbacks (PROTOCOL.md §3, §7).
 * The same scheme is used by the Liberty network, so one verifier on a game
 * backend handles both.
 */
final class RewardSigner
{
    /** @param array<string, mixed> $payload */
    public static function receipt(array $payload, string $secret): string
    {
        $body = self::b64(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $body.'.'.self::b64(hash_hmac('sha256', $body, $secret, true));
    }

    /** @return array<string, mixed>|null the payload when the signature is valid */
    public static function verifyReceipt(string $receipt, string $secret): ?array
    {
        [$body, $sig] = array_pad(explode('.', $receipt, 2), 2, '');
        if (! hash_equals(self::b64(hash_hmac('sha256', $body, $secret, true)), $sig)) {
            return null;
        }
        $json = base64_decode(strtr($body, '-_', '+/'), true);

        return is_string($json) ? json_decode($json, true) : null;
    }

    /**
     * The callback URL with its query: fixed parameter order, then signature.
     *
     * @param  array<string, scalar|null>  $params
     */
    public static function callbackUrl(string $callbackUrl, array $params, string $secret, int $keyId = 1): string
    {
        $order = ['ad_network', 'ad_unit', 'reward_type', 'reward_amount', 'timestamp', 'transaction_id', 'user_id', 'custom_data'];
        $query = [];
        foreach ($order as $key) {
            $query[$key] = (string) ($params[$key] ?? '');
        }
        $query['key_id'] = (string) $keyId;
        $signed = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $separator = str_contains($callbackUrl, '?') ? '&' : '?';

        return $callbackUrl.$separator.$signed.'&signature='.hash_hmac('sha256', $signed, $secret);
    }

    /** Verifies a callback query string as a game backend would. */
    public static function verifyCallbackQuery(string $query, string $secret): bool
    {
        $pos = strrpos($query, '&signature=');
        if ($pos === false) {
            return false;
        }
        $signed = substr($query, 0, $pos);
        // Only the protocol's parameters are signed; drop any the callback URL itself carried.
        $start = strpos($signed, 'ad_network=');
        $signed = $start === false ? $signed : substr($signed, $start);

        return hash_equals(hash_hmac('sha256', $signed, $secret), substr($query, $pos + 11));
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
