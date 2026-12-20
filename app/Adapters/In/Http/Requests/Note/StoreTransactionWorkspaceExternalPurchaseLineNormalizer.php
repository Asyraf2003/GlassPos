<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Requests\Note;

final class StoreTransactionWorkspaceExternalPurchaseLineNormalizer
{
    /**
     * @param mixed $value
     * @return array<string, mixed>
     */
    public static function normalize(mixed $value): array
    {
        $line = self::firstArrayItem($value);

        return [
            'label' => self::trimOrNull($line['label'] ?? null),
            'qty' => NoteIntegerInput::parse($line['qty'] ?? null, 'qty'),
            'unit_cost_rupiah' => NoteIntegerInput::parse($line['unit_cost_rupiah'] ?? null, 'unit_cost_rupiah'),
            'total_rupiah' => NoteIntegerInput::parse($line['total_rupiah'] ?? null, 'total_rupiah'),
        ];
    }

    /**
     * @param mixed $value
     * @return array<string, mixed>
     */
    private static function firstArrayItem(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $first = array_values($value)[0] ?? [];

        return is_array($first) ? $first : [];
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
