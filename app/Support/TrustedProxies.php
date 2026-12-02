<?php

namespace App\Support;

/**
 * Which upstream servers may tell us the visitor's real IP
 * (X-Forwarded-For / X-Forwarded-Proto).
 *
 * Only Cloudflare's edge — never "*". Trusting every sender let anyone who
 * connected directly set X-Forwarded-For and appear as any IP, defeating
 * login rate limiting, IP blocking, geo restriction and audit-log IPs.
 *
 * Requests that don't come through Cloudflare keep their real connecting
 * IP, so this is safe with or without Cloudflare in front of the site.
 *
 * Source: https://www.cloudflare.com/ips-v4 and /ips-v6 (checked 2026-12-02).
 * Extra proxies (e.g. a load balancer) can be added with TRUSTED_PROXIES,
 * a comma-separated list of IPs/CIDRs.
 */
class TrustedProxies
{
    public const CLOUDFLARE = [
        // IPv4
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        // IPv6
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /** @return list<string> */
    public static function all(): array
    {
        $extra = array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))));

        return array_values(array_unique([...self::CLOUDFLARE, ...$extra]));
    }
}
