<?php

declare(strict_types=1);

namespace App\Application\Note\Services\CurrentRevision;

final class RevisionSettlementRemainders
{
    public static function merge(
        array $lines,
        array &$paymentTotals,
        array &$refundTotals,
        int $allocatedRemainder,
        int $refundedRemainder,
    ): void {
        foreach ($lines as $line) {
            $key = $line->workItemRootId() ?? $line->id();
            $subtotal = $line->subtotalRupiah();
            $currentAllocated = $paymentTotals[$key] ?? 0;
            $allocationRoom = max($subtotal - $currentAllocated, 0);
            $allocated = min($allocatedRemainder, $allocationRoom);

            if ($allocated > 0) {
                $paymentTotals[$key] = $currentAllocated + $allocated;
                $allocatedRemainder -= $allocated;
            }

            $currentRefunded = $refundTotals[$key] ?? 0;
            $refundable = max(($paymentTotals[$key] ?? 0) - $currentRefunded, 0);
            $refunded = min($refundedRemainder, $refundable);

            if ($refunded > 0) {
                $refundTotals[$key] = $currentRefunded + $refunded;
                $refundedRemainder -= $refunded;
            }
        }
    }

}
