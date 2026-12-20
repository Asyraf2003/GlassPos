<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Requests\Note;

final class StoreTransactionWorkspaceServiceNormalizer
{
    /**
     * @param mixed $value
     * @return array<string, mixed>
     */
    public static function normalize(mixed $value): array
    {
        $service = is_array($value) ? $value : [];

        return [
            'name' => self::trimOrNull($service['name'] ?? null),
            'price_rupiah' => NoteIntegerInput::parse($service['price_rupiah'] ?? null, 'price_rupiah'),
            'notes' => self::trimOrNull($service['notes'] ?? null),
        ];
    }

    private static function trimOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
