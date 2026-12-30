<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Ports\Out\Note\NoteReaderPort;
use App\Ports\Out\Note\NoteRevisionSurplusRefundPaymentReaderPort;

final class NoteDetailPageDataBuilder
{
    public function __construct(
        private readonly NoteRevisionSurplusRefundPaymentReaderPort $revisionRefunds,
        private readonly NoteReaderPort $notes,
        private readonly NoteDetailOperationalPayloadBuilder $operationals,
        private readonly NoteDetailHeaderPayloadBuilder $headerPayloads,
        private readonly NoteRefundPaymentOptionsBuilder $refundPaymentOptions,
        private readonly NoteProductOptionsBuilder $products,
        private readonly NoteCorrectionHistoryBuilder $history,
        private readonly NoteWorkspacePanelDataBuilder $workspacePanel,
        private readonly NoteBillingProjectionBuilder $billingProjection,
        private readonly NoteDetailRevisionViewDataBuilder $revisionView,
        private readonly NoteRevisionSurplusDispositionActionViewDataBuilder $surplusDispositions,
        private readonly NoteSurplusDispositionAuditTimelineBuilder $surplusDispositionAuditTimeline,
        private readonly NotePaymentTimelineBuilder $paymentTimeline,
        private readonly NoteRefundTimelineBuilder $refundTimeline,
        private readonly NoteDetailNotePayloadBuilder $notePayloads,
        private readonly \App\Core\Payment\Policies\DepositPolicy $depositPolicy = new \App\Core\Payment\Policies\DepositPolicy(),
    ) {}

    public function build(string $noteId): ?array
    {
        $note = $this->notes->getById(trim($noteId));
        if ($note === null) {
            return null;
        }

        $workspacePanel = $this->workspacePanel->build($noteId);
        if ($workspacePanel === null) {
            return null;
        }

        $minimum = $this->depositPolicy->minimum($note);
        $operational = $this->operationals->build((array) ($workspacePanel['note_totals'] ?? []));
        $operational['minimum_dp'] = $minimum;
        $billingRows = $this->billingProjection->buildFromWorkspaceRows($workspacePanel['rows'], $note->id());
        $history = $this->history->build($note->id());
        $refundOptions = $this->refundPaymentOptions->build($note->id());
        $revisionView = $this->revisionView->build($note);
        $surplusDisposition = $this->surplusDispositions->build($note->id());
        $surplusDispositionAuditTimeline = $this->surplusDispositionAuditTimeline->build($note->id());
        $paymentTimeline = $this->paymentTimeline->build(
            $note->id(),
            (int) $operational['grand_total_rupiah'],
        );
        $refundTimeline = $this->refundTimeline->build($note->id());

        $refundRows = array_values(array_filter(
            $workspacePanel['rows'],
            static fn (array $row): bool => (bool) ($row['can_refund'] ?? false)
        ));

        $hasOutstanding = count(array_filter(
            $billingRows,
            static fn (array $row): bool => (int) ($row['outstanding_rupiah'] ?? 0) > 0
        )) > 0;

        return [
            'pageTitle' => 'Detail Nota',
            'workspace_panel' => $workspacePanel,
            'note' => $this->notePayloads->build(
                $this->headerPayloads->build($note, $revisionView, $operational),
                $workspacePanel,
                $operational,
                $refundOptions,
                $refundRows,
                $billingRows,
                $revisionView['revision_timeline'],
                $surplusDisposition,
                $surplusDispositionAuditTimeline,
                $paymentTimeline,
                $refundTimeline,
                $history,
                $note->isOpen(),
                $note->isClosed(),
                $note->isRefunded(),
                $hasOutstanding,
                $note->isCancelled(),
            ) + ['revision_refunded_rupiah' => $this->revisionRefunds->sumActiveAmountByNoteRootId($note->id())],
            'productOptions' => $this->products->build(),
        ];
    }
}
