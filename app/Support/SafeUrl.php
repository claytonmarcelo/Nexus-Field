<?php

namespace App\Support;

/**
 * Validação anti-SSRF para URLs fornecidas por usuários ou integrações.
 * Aceita apenas http/https e bloqueia loopback, redes privadas e link-local.
 */
final class SafeUrl
{
    public static function isSafe(?string $url, bool $resolveDns = false): bool
    {
        if ($url === null || trim($url) === '') {
            return false;
        }

        $parsed = parse_url(trim($url));

        if (! is_array($parsed)) {
            return false;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if (in_array($host, ['localhost', 'localhost.localdomain', '0.0.0.0', '::1', '[::1]'], true)) {
            return false;
        }

        if (str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.localhost')) {
            return false;
        }

        $hostClean = trim($host, '[]');

        if (filter_var($hostClean, FILTER_VALIDATE_IP) !== false) {
            return self::isPublicIp($hostClean);
        }

        if ($resolveDns) {
            $records = @dns_get_record($hostClean, DNS_A | DNS_AAAA);
            if (! is_array($records) || $records === []) {
                return false;
            }

            foreach ($records as $record) {
                $ip = $record['ip'] ?? $record['ipv6'] ?? null;
                if (is_string($ip) && ! self::isPublicIp($ip)) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }
}
