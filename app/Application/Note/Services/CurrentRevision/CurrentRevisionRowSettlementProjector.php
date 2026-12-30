<?php

declare(strict_types=1);

namespace App\Application\Note\Services\CurrentRevision;

use App\Application\Note\Services\NoteOperationalComponentAllocationTotalsGrouper;
use App\Core\Note\Revision\NoteRevisionLineSnapshot;
use App\Ports\Out\Payment\CustomerRefundReaderPort;
use App\Ports\Out\Payment\PaymentAllocationReaderPort;
use App\Ports\Out\Payment\PaymentComponentAllocationReaderPort;
use App\Ports\Out\Payment\RefundComponentAllocationReaderPort;

final class CurrentRevisionRowSettlementProjector
{
    public function __construct(
        private readonly \App\Ports\Out\Payment\DepositPort $deposits,
        private readonly PaymentComponentAllocationReaderPort $componentPayments,
        private readonly RefundComponentAllocationReaderPort $componentRefunds,
        private readonly PaymentAllocationReaderPort $legacyPayments,
        private readonly CustomerRefundReaderPort $legacyRefunds,
        private readonly NoteOperationalComponentAllocationTotalsGrouper $totalsGrouper,
        private readonly CurrentRevisionComponentSettlementSummaryBuilder $componentSummary,
        private readonly CurrentRevisionLegacySettlementSummaryBuilder $legacySummary,
    ) {
    }

    /**
     * @param list<NoteRevisionLineSnapshot> $lines
     * @return array<string, array<string, int|string>>
     */
    public function build(string $noteId, array $lines): array
    {
        usort($lines, static fn (NoteRevisionLineSnapshot $a, NoteRevisionLineSnapshot $b): int => $a->lineNo() <=> $b->lineNo());

        $paymentAllocations = $this->componentPayments->listByNoteId($noteId);
        $refundAllocations = $this->componentRefunds->listByNoteId($noteId);
        $paymentTotals = $this->totalsGrouper->paymentTotals($paymentAllocations);
        $refundTotals = $this->totalsGrouper->refundTotals($refundAllocations);
        $componentPaymentTotals = $this->totalsGrouper->componentPaymentTotals($paymentAllocations);
        $componentRefundTotals = $this->totalsGrouper->componentRefundTotals($refundAllocations);

        $totalAllocated = $this->legacyPayments->getTotalAllocatedAmountByNoteId($noteId)->amount();
        $totalRefunded = $this->legacyRefunds->getTotalRefundedAmountByNoteId($noteId)->amount();

        if ($paymentTotals !== [] || $refundTotals !== []) {
            RevisionSettlementRemainders::merge(
                $lines,
                $paymentTotals,
                $refundTotals,
                max($totalAllocated - array_sum($paymentTotals), 0),
                max($totalRefunded - array_sum($refundTotals), 0),
            );

            $rows = $this->componentSummary->build(
                $lines,
                $paymentTotals,
                $refundTotals,
                $componentPaymentTotals,
                $componentRefundTotals,
            );
            foreach ($this->deposits->retained($noteId) as $id => $amount) {
                if (isset($rows[$id])) {
                    $rows[$id]['outstanding_rupiah'] = 0;
                    $rows[$id]['settlement_label'] = 'refund';
                }
            }

            return $rows;
        }

        return $this->legacySummary->build(
            $lines,
            $totalAllocated,
            $totalRefunded,
        );
    }
}
