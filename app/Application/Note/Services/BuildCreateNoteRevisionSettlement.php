<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Application\Note\DTO\NoteRevisionSettlement;
use App\Ports\Out\Note\NoteRevisionSurplusDispositionReaderPort;
use App\Ports\Out\Note\NoteRevisionSurplusRefundPaymentReaderPort;
use App\Ports\Out\Payment\CustomerRefundReaderPort;
use App\Ports\Out\Payment\PaymentAllocationReaderPort;
use App\Ports\Out\Payment\PaymentComponentAllocationReaderPort;
use App\Ports\Out\Payment\RefundComponentAllocationReaderPort;
use DateTimeImmutable;

final class BuildCreateNoteRevisionSettlement
{
    public function __construct(
        private readonly PaymentComponentAllocationReaderPort $componentPayments,
        private readonly PaymentAllocationReaderPort $legacyPayments,
        private readonly RefundComponentAllocationReaderPort $componentRefunds,
        private readonly CustomerRefundReaderPort $legacyRefunds,
        private readonly NoteRevisionSurplusRefundPaymentReaderPort $surplusRefundPayments,
        private readonly NoteRevisionSurplusDispositionReaderPort $surplusDispositions,
        private readonly BuildNoteRevisionSettlement $builder,
        private readonly ?\App\Ports\Out\Payment\DepositPort $deposits = null,
    ) {
    }

    public function build(
        string $id,
        string $noteRevisionId,
        string $noteRootId,
        int $grossTotalRupiah,
        DateTimeImmutable $createdAt,
    ): NoteRevisionSettlement {
        $componentPaid = $this->componentPayments
            ->getTotalAllocatedAmountByNoteId($noteRootId)
            ->amount();

        $componentRefunded = $this->componentRefunds
            ->getTotalRefundedAmountByNoteId($noteRootId)
            ->amount();

        $allocatedPaid = $this->legacyPayments
            ->getTotalAllocatedAmountByNoteId($noteRootId)
            ->amount();

        $grossLinkedPaid = $this->legacyPayments
            ->getTotalPaymentAmountByNoteId($noteRootId)
            ->amount();

        $carryForwardPaid = max(
            $allocatedPaid,
            $grossLinkedPaid,
            $componentPaid,
        );

        $ordinaryRefunded = max(
            $this->legacyRefunds->getTotalRefundedAmountByNoteId($noteRootId)->amount(),
            $componentRefunded,
        );

        $surplusRefundPaid = $this->surplusRefundPayments
            ->sumActiveAmountByNoteRootId($noteRootId);

        $surplusRefundDue = $this->surplusDispositions
            ->sumActiveRefundDueAmountByNoteRootId($noteRootId);

        $surplusObligationEffect = max($surplusRefundPaid, $surplusRefundDue);

        $carryForwardRefunded = $ordinaryRefunded + $surplusObligationEffect;

        return $this->builder->build(
            $id,
            $noteRevisionId,
            $noteRootId,
            $grossTotalRupiah,
            max(0, $carryForwardPaid - array_sum($this->deposits?->retained($noteRootId) ?? [])),
            $carryForwardRefunded,
            $createdAt,
        );
    }
}
