<?php

declare(strict_types=1);

namespace App\Application\Note\UseCases;

use App\Application\Note\Policies\CashierNoteAccessGuard;
use App\Application\Note\Services\ApplyNoteRevisionAsActiveReplacement;
use App\Application\Note\Services\CreateTransactionWorkspaceInlinePaymentRecorder;
use App\Application\Note\Services\NoteCurrentRevisionResolver;
use App\Application\Note\Services\NoteHistoryProjectionService;
use App\Application\Note\Services\NotePaymentSettlementPreviewResolver;
use App\Application\Note\Services\NoteRevisionBootstrapFactory;
use App\Application\Note\Services\ReopenNoteForRevisionOutstanding;
use App\Core\Note\Revision\NoteRevision;
use App\Ports\Out\ClockPort;
use App\Ports\Out\IdentityAccess\ActorAccessReaderPort;
use App\Ports\Out\Note\NoteReaderPort;

final class CreateNoteRevisionWorkflow
{
    public function __construct(
        private readonly CashierNoteAccessGuard $cashierDates,
        private readonly ActorAccessReaderPort $actors,
        private readonly NoteReaderPort $notes,
        private readonly NoteCurrentRevisionResolver $current,
        private readonly NoteRevisionBootstrapFactory $factory,
        private readonly CreateNoteRevisionPayloadNoteBuilder $payloadNotes,
        private readonly CreateNoteRevisionSettlementCommitter $settlementCommits,
        private readonly ApplyNoteRevisionAsActiveReplacement $applier,
        private readonly ReopenNoteForRevisionOutstanding $reopen,
        private readonly CreateTransactionWorkspaceInlinePaymentRecorder $payments,
        private readonly CreateNoteRevisionPaymentResultFactory $paymentResults,
        private readonly CreateNoteRevisionCurrentBaseGuard $baseGuard,
        private readonly NotePaymentSettlementPreviewResolver $preview,
        private readonly NoteHistoryProjectionService $projection,
        private readonly ClockPort $clock,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function execute(
        string $noteRootId,
        array $payload,
        ?string $actorId,
        bool $enforceWorkspaceEditability = true,
        ?NoteRevision $trustedSnapshot = null,
        string $sourceChannel = 'transaction_workspace',
    ): CreateNoteRevisionResult {
        $root = $this->notes->getByIdForUpdate(trim($noteRootId));

        if ($root === null) {
            return CreateNoteRevisionResult::failure('Root note tidak ditemukan.');
        }
        $root->assertNotCancelled();

        // Recheck both dates on the locked note before replacing any inventory or payments.
        if ($actorId && $this->actors->findByActorId($actorId)?->isKasir()) {
            $now = $this->clock->now();
            $this->cashierDates->assertCanView($root, $now);
            if (! $this->cashierDates->allowsDate((string) ($payload['note']['transaction_date'] ?? ''), $now)) {
                return CreateNoteRevisionResult::failure('Tanggal revisi kasir harus hari ini atau kemarin.');
            }
        }

        $current = $this->current->resolveOrFail($root->id());
        $invalid = $this->baseGuard->validate($root, $current, $payload, $enforceWorkspaceEditability);
        if ($invalid !== null) {
            return $invalid;
        }

        $number = $this->current->nextRevisionNumber($root->id());
        $reason = (string) ($payload['reason'] ?? '');
        $replacement = $this->payloadNotes->build(
            $root->id(),
            $payload,
            $current,
            $root->workItems(),
            $actorId,
            $sourceChannel,
        );

        if (isset($payload['expected_net_paid_rupiah'])) {
            $preview = $this->preview->preview($root->id());
            if ($preview->isFailure()
                || (int) $payload['expected_net_paid_rupiah'] !== $preview->data()['net_paid_rupiah']
                || (int) ($payload['expected_total_rupiah'] ?? -1) !== $replacement->totalRupiah()->amount()) {
                return CreateNoteRevisionResult::failure('Tagihan atau pembayaran berubah. Muat revisi terbaru sebelum menyimpan.', ['code' => 'STALE_REVISION']);
            }
        }

        $revisionId = sprintf('%s-r%03d', $root->id(), $number);
        $createdAt = $this->clock->now();
        $this->applier->apply($root, $replacement, $payload['items'] ?? [], $trustedSnapshot);
        $this->reopen->reopenIfNeeded($root, $revisionId, $actorId, $reason, $createdAt);
        $paymentSummary = $this->payments->record($root, $payload['inline_payment'] ?? [], [
            'actor_id' => $actorId,
            'revision_id' => $revisionId,
            'source_channel' => $sourceChannel,
        ]);

        $revision = $this->factory->createNextRevision(
            $revisionId,
            $current->id(),
            $number,
            $root,
            $actorId,
            $createdAt,
            $reason,
        );

        $result = $this->settlementCommits->commit(
            $revisionId,
            $root->id(),
            $current->id(),
            $root->totalRupiah()->amount(),
            $actorId,
            $reason,
            $revision,
            $createdAt,
            $sourceChannel,
        );

        $this->projection->syncNote($root->id());

        return $this->paymentResults->withPaymentSummary($result, $paymentSummary);
    }
}
