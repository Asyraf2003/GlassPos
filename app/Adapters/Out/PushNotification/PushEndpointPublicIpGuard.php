<?php

declare(strict_types=1);

namespace App\Adapters\Out\PushNotification;

use App\Core\PushNotification\PushEndpointUrlPolicy;
use App\Core\Shared\Exceptions\DomainException;

final class PushEndpointPublicIpGuard
{
    /**
     * @param list<string> $extraAllowedHosts
     */
    public static function assertSafe(string $endpoint, array $extraAllowedHosts = []): void
    {
        PushEndpointUrlPolicy::assertAllowed($endpoint, $extraAllowedHosts);

        $host = strtolower(rtrim((string) parse_url(trim($endpoint), PHP_URL_HOST), '.'));

        if ($host === '') {
            throw new DomainException('Host endpoint push tidak valid.');
        }

        $ips = self::resolveIps($host);

        if ($ips === []) {
            throw new DomainException('Host endpoint push gagal diresolusi.');
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new DomainException('Endpoint push mengarah ke alamat jaringan privat/internal.');
            }
        }
    }

    public static function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }

    /**
     * @return list<string>
     */
    private static function resolveIps(string $host): array
    {
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);

        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ip']) && is_string($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $fallback = @gethostbynamel($host);
            if (is_array($fallback)) {
                $ips = array_values(array_filter($fallback, 'is_string'));
            }
        }

        return array_values(array_unique($ips));
    }
}
