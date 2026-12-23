<?php

declare(strict_types=1);

namespace App\Adapters\Out\Audit;

final class AuditLegacyEntityResolver
{
    public function type(array $context): ?string
    {
        return match (true) {
            isset($context['note_id']), isset($context['note_root_id']) => 'note',
            isset($context['capability']) => 'capability',
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $context
     */
    public function resolve(array $context): ?string
    {
        foreach ($this->candidateKeys() as $key) {
            $value = $this->nullableScalar($context[$key] ?? null);

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function candidateKeys(): array
    {
        return [
            'note_id',
            'note_root_id',
            'supplier_invoice_id',
            'supplier_payment_id',
            'supplier_receipt_id',
            'product_id',
            'employee_id',
            'debt_id',
            'payroll_id',
            'capability',
        ];
    }

    private function nullableScalar(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
