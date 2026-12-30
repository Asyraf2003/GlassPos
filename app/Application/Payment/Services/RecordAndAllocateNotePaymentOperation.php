<?php

declare(strict_types=1);

namespace App\Application\Payment\Services;

use App\Application\Note\Services\AutoCloseNoteWhenFullyPaid;
use App\Application\Note\Services\NoteOutstandingPaymentAmountResolver;
use App\Application\Payment\DTO\RecordedNotePayment;
use App\Core\Payment\CustomerPayment\CustomerPayment;
use App\Core\Payment\Policies\PaymentAllocationPolicy;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Shared\ValueObjects\Money;
use App\Ports\Out\Note\NoteReaderPort;
use App\Ports\Out\Payment\CustomerPaymentWriterPort;
use App\Ports\Out\Payment\PaymentAllocationReaderPort;
use App\Ports\Out\Payment\PaymentComponentAllocationWriterPort;
use App\Ports\Out\Payment\RefundComponentAllocationReaderPort;
use App\Ports\Out\UuidPort;

final class RecordAndAllocateNotePaymentOperation
{
    public function __construct(
        private readonly \App\Ports\Out\Payment\DepositPort $deposits,
        private readonly CustomerPaymentWriterPort $payments,
        private readonly PaymentAllocationReaderPort $allocations,
        private readonly RefundComponentAllocationReaderPort $refunds,
        private readonly PaymentComponentAllocationWriterPort $allocationWriter,
        private readonly NoteReaderPort $notes,
        private readonly PaymentAllocationPolicy $policy,
        private readonly NoteOutstandingPaymentAmountResolver $balance,
        private readonly ResolveNotePaymentTargetComponents $targetComponents,
        private readonly AllocatePaymentAcrossComponents $allocator,
        private readonly AutoCloseNoteWhenFullyPaid $autoClose,
        private readonly UuidPort $uuid,
        private readonly BuildCustomerPaymentCashDetail $cashDetails,
        private readonly \App\Core\Payment\Policies\DepositPolicy $depositPolicy = new \App\Core\Payment\Policies\DepositPolicy(),
    ) {}

    public function execute(
        string $noteId,
        int $amountRupiah,
        string $paidAt,
        array $selectedRowIds = [],
        string $paymentMethod = CustomerPayment::METHOD_UNKNOWN,
        ?int $amountReceivedRupiah = null,
    ): RecordedNotePayment {
        $note = $this->notes->getByIdForUpdate(trim($noteId))
            ?? throw new DomainException('Target payment allocation tidak ditemukan.');
        $note->assertNotCancelled();

        $amount = Money::fromInt($amountRupiah);
        $payment = CustomerPayment::create(
            $this->uuid->generate(),
            $amount,
            PaymentDateParser::parseYmd($paidAt, 'Tanggal pembayaran tidak valid.'),
            $paymentMethod,
        );

        $cashDetail = $this->cashDetails->execute($payment, $amount, $amountReceivedRupiah);

        $grossAllocatedByNote = $this->allocations->getTotalAllocatedAmountByNoteId($note->id());
        $refundedByNote = $this->refunds->getTotalRefundedAmountByNoteId($note->id());
        $netAllocatedByNote = Money::fromInt(max($grossAllocatedByNote->amount() - $refundedByNote->amount() - array_sum($this->deposits->retained($noteId)), 0));

        $this->policy->assertAllocatable(
            $amount,
            $payment->amountRupiah(),
            Money::zero(),
            $note->totalRupiah(),
            $netAllocatedByNote,
        );

        $balance = $this->balance->resolveFull($note->id());
        if ($balance->isFailure()) {
            throw new DomainException($balance->message() ?? 'Nota tidak memiliki sisa tagihan.');
        }
        PaymentAllocationPolicy::assertSettlement(
            $balance->data()['net_paid_rupiah'],
            $balance->data()['outstanding_rupiah'],
            $amountRupiah,
        );

        if ($amountRupiah < $balance->data()['outstanding_rupiah']) {
            $this->depositPolicy->check($note, $amountRupiah);
            $this->deposits->record($noteId, $amountRupiah);
        }
        $components = $this->targetComponents->resolve($note, $selectedRowIds);

        $allocations = $this->allocator->allocate($payment->id(), $note->id(), $amount, $components);

        $this->payments->create($payment, $cashDetail);
        $this->allocationWriter->createMany($allocations);
        $this->autoClose->closeIfEligible($note, $payment->id());

        return new RecordedNotePayment($payment, count($allocations), $cashDetail);
    }
}
