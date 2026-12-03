<?php

namespace App\Support;

/**
 * Guards outbound requests to URLs that users supply (reward callbacks)
 * against SSRF: the URL must be https on the default port, and every address
 * its host resolves to must be public (no private, loopback, link-local,
 * metadata or reserved ranges, IPv4 or IPv6).
 *
 * check() returns the address to connect to; callers pin it (CURLOPT_RESOLVE)
 * so DNS cannot change between the check and the request (rebinding).
 */
final class PublicUrl
{
    /** @var (callable(string): list<string>)|null test seam: host => IPs */
    public static $resolver = null;

    public const DISALLOWED = 'disallowed';

    public const UNRESOLVED = 'unresolved';

    /**
     * @return array{host: string, ip: string, port: int, literal: bool}|null null when the URL is not allowed
     */
    public static function check(string $url, bool $allowPrivate = false): ?array
    {
        $result = self::inspect($url, $allowPrivate);

        return is_array($result) ? $result : null;
    }

    /**
     * Like check(), but says why a URL was refused: DISALLOWED (permanent: wrong
     * scheme/port or a non-public address) or UNRESOLVED (DNS gave no answer,
     * which may be temporary).
     *
     * @return array{host: string, ip: string, port: int, literal: bool}|string
     */
    public static function inspect(string $url, bool $allowPrivate = false): array|string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])) {
            return self::DISALLOWED;
        }
        $port = (int) ($parts['port'] ?? 443);
        if ($port !== 443) {
            return self::DISALLOWED;
        }

        $host = strtolower(trim($parts['host'], '[]'));
        $literal = (bool) filter_var($host, FILTER_VALIDATE_IP);
        $localName = $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal');
        if ($localName && ! $allowPrivate) {
            return self::DISALLOWED;
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return ['host' => $host, 'ip' => '127.0.0.1', 'port' => $port, 'literal' => false];
        }

        $ips = $literal ? [$host] : self::resolve($host);
        if ($ips === []) {
            return self::UNRESOLVED;
        }
        foreach ($ips as $ip) {
            if (! $allowPrivate && ! self::isPublicIp($ip)) {
                return self::DISALLOWED;
            }
        }

        return ['host' => $host, 'ip' => $ips[0], 'port' => $port, 'literal' => $literal];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        // IPv4-mapped IPv6 (::ffff:10.0.0.1) is judged as the IPv4 address.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // Ranges PHP's flags miss: CGNAT, IETF/test nets, benchmarking, multicast,
        // IPv6 unique-local, link-local, site-local, multicast, NAT64, documentation.
        foreach (['100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15', '198.51.100.0/24',
            '203.0.113.0/24', '224.0.0.0/4', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
            '64:ff9b::/96', '2001:db8::/32', '2001:2::/48', '100::/64', '::/128', '::1/128'] as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return array_values((self::$resolver)($host));
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn ($r) => $r['ip'] ?? $r['ipv6'] ?? null, $records)));
    }

    private static function inCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;

        return $rest === 0 || ((ord($ipBin[$bytes]) ^ ord($subnetBin[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0;
    }
}
