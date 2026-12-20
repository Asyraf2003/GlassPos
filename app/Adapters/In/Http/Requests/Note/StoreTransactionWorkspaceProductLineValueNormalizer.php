<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Requests\Note;

final class StoreTransactionWorkspaceProductLineValueNormalizer
{
    /**
     * @param array<string, mixed> $line
     * @return array<string, mixed>
     */
    public static function normalize(array $line): array
    {
        return [
            'product_id' => self::trimOrNull($line['product_id'] ?? null),
            'qty' => NoteIntegerInput::parse($line['qty'] ?? null, 'qty'),
            'unit_price_rupiah' => NoteIntegerInput::parse($line['unit_price_rupiah'] ?? null, 'unit_price_rupiah'),
            'price_basis' => self::trimOrNull($line['price_basis'] ?? null),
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
