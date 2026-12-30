<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Support;

final class TrustedProxiesConfig
{
    /**
     * @return string|list<string>|null
     */
    public static function resolve(mixed $raw): string|array|null
    {
        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);

        if ($trimmed === '' || $trimmed === '*') {
            return null;
        }

        if (strtoupper($trimmed) === 'REMOTE_ADDR') {
            return 'REMOTE_ADDR';
        }

        $entries = array_values(array_filter(
            array_map(static fn (string $item): string => trim($item), explode(',', $trimmed)),
            static fn (string $item): bool => $item !== '' && $item !== '*',
        ));

        return $entries === [] ? null : $entries;
    }
}
