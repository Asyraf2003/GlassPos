<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Support;

final class SafeReturnToUrl
{
    public static function resolve(mixed $value, string $allowedAbsoluteUrl, string $allowedRelativePath): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $trimmed) === 1 || str_starts_with($trimmed, '//')) {
            return null;
        }

        $parsed = parse_url($trimmed);
        $expected = parse_url($allowedAbsoluteUrl);

        if (! is_array($parsed) || ! is_array($expected)) {
            return null;
        }

        if (isset($parsed['user']) || isset($parsed['pass'])) {
            return null;
        }

        $path = (string) ($parsed['path'] ?? '');
        $expectedPath = '/'.ltrim($allowedRelativePath, '/');

        if ($path !== $expectedPath) {
            return null;
        }

        if (isset($parsed['scheme']) || isset($parsed['host']) || isset($parsed['port'])) {
            $sameScheme = strtolower((string) ($parsed['scheme'] ?? '')) === strtolower((string) ($expected['scheme'] ?? ''));
            $sameHost = strtolower((string) ($parsed['host'] ?? '')) === strtolower((string) ($expected['host'] ?? ''));
            $samePort = ($parsed['port'] ?? null) === ($expected['port'] ?? null);

            if (! $sameScheme || ! $sameHost || ! $samePort) {
                return null;
            }
        }

        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?'.$parsed['query'] : '';

        return $expectedPath.$query;
    }
}
