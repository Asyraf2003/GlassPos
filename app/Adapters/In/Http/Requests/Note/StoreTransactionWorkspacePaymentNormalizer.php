<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Requests\Note;

final class StoreTransactionWorkspacePaymentNormalizer
{
    /**
     * @param mixed $value
     * @return array<string, mixed>
     */
    public static function normalize(mixed $value): array
    {
        $payment = is_array($value) ? $value : [];

        return [
            'decision' => self::trimOrNull($payment['decision'] ?? 'skip') ?? 'skip',
            'payment_method' => self::trimOrNull($payment['payment_method'] ?? null),
            'paid_at' => self::trimOrNull($payment['paid_at'] ?? null),
            'amount_paid_rupiah' => NoteIntegerInput::parse($payment['amount_paid_rupiah'] ?? null, 'amount_paid_rupiah'),
            'amount_received_rupiah' => NoteIntegerInput::parse($payment['amount_received_rupiah'] ?? null, 'amount_received_rupiah'),
            'notes' => self::trimOrNull($payment['notes'] ?? null),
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
