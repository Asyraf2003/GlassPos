<?php

declare(strict_types=1);

namespace App\Core\PushNotification;

use App\Core\Shared\Exceptions\DomainException;

final class PushEndpointUrlPolicy
{
    /** @var list<string> */
    private const ALLOWED_EXACT_HOSTS = [
        'fcm.googleapis.com',
        'android.googleapis.com',
        'push.services.mozilla.com',
        'updates.push.services.mozilla.com',
        'web.push.apple.com',
    ];

    /** @var list<string> */
    private const ALLOWED_HOST_SUFFIXES = [
        '.push.services.mozilla.com',
        '.push.apple.com',
        '.notify.windows.com',
        '.push.samsungosp.com',
    ];

    /** @param list<string> $extraAllowedHosts */
    public static function isAllowed(string $endpoint, array $extraAllowedHosts = []): bool
    {
        $trimmed = trim($endpoint);
        if ($trimmed === '' || strlen($trimmed) > 4096) {
            return false;
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));

        if ($scheme !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        return self::isAllowedHost($host, $extraAllowedHosts);
    }

    /** @param list<string> $extraAllowedHosts */
    public static function assertAllowed(string $endpoint, array $extraAllowedHosts = []): void
    {
        if (! self::isAllowed($endpoint, $extraAllowedHosts)) {
            throw new DomainException('Endpoint push notification tidak diizinkan.');
        }
    }

    /** @param list<string> $extraAllowedHosts */
    private static function isAllowedHost(string $host, array $extraAllowedHosts): bool
    {
        if (in_array($host, self::ALLOWED_EXACT_HOSTS, true)) {
            return true;
        }

        foreach (self::ALLOWED_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix) && strlen($host) > strlen($suffix)) {
                return true;
            }
        }

        foreach ($extraAllowedHosts as $extra) {
            $normalized = strtolower(trim($extra));
            if ($normalized !== '' && $host === $normalized) {
                return true;
            }
        }

        return false;
    }
}
