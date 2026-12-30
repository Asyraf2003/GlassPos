<?php

declare(strict_types=1);

namespace App\Application\Note\UseCases;

use App\Application\Note\Services\EditableWorkspaceNoteGuard;
use App\Application\Note\Policies\CashierNoteAccessGuard;
use App\Ports\Out\IdentityAccess\ActorAccessReaderPort;
use App\Application\Note\Services\NotePaymentSettlementPreviewResolver;
use App\Core\Note\Note\Note;
use App\Core\Note\Revision\NoteRevision;

final class CreateNoteRevisionCurrentBaseGuard
{
    public function __construct(
        private readonly NotePaymentSettlementPreviewResolver $preview,

        private readonly ActorAccessReaderPort $actors,

        private readonly CashierNoteAccessGuard $cashierDates,
        private readonly \App\Ports\Out\ClockPort $clock,
        private readonly EditableWorkspaceNoteGuard $guard,
    ) {}

    public function validate(Note $root, NoteRevision $current, array $payload, bool $enforceWorkspaceEditability, ?string $actorId): ?CreateNoteRevisionResult
    {
        // Recheck both dates on the locked note before replacing any inventory or payments.
        if ($actorId && $this->actors->findByActorId($actorId)?->isKasir()) {
            $now = $this->clock->now();
            $this->cashierDates->assertCanView($root, $now);
            if (! $this->cashierDates->allowsDate((string) ($payload['note']['transaction_date'] ?? ''), $now)) {
                return CreateNoteRevisionResult::failure('Tanggal revisi kasir harus hari ini atau kemarin.');
            }
        }

        if ($root->isRefunded()) {
            return CreateNoteRevisionResult::failure('Semua rincian sudah dibatalkan. Buat nota baru untuk belanja berikutnya.');
        }

        if (trim((string) ($payload['base_revision_id'] ?? '')) !== $current->id()) {
            return CreateNoteRevisionResult::failure('STALE_REVISION: Nota telah berubah. Muat ulang editor sebelum menyimpan.', ['code' => 'STALE_REVISION']);
        }

        if ($enforceWorkspaceEditability) {
            $this->guard->assertEditable($root->id());
        }

        return null;
    }

    public function checkAmounts(Note $root, Note $replacement, array $payload): ?CreateNoteRevisionResult
    {
        if (isset($payload['expected_net_paid_rupiah'])) {
            $preview = $this->preview->preview($root->id());
            if ($preview->isFailure()
                || (int) $payload['expected_net_paid_rupiah'] !== $preview->data()['net_paid_rupiah']
                || (int) ($payload['expected_total_rupiah'] ?? -1) !== $replacement->totalRupiah()->amount()) {
                return CreateNoteRevisionResult::failure('Tagihan atau pembayaran berubah. Muat revisi terbaru sebelum menyimpan.', ['code' => 'STALE_REVISION']);
            }
        }

        return null;
    }
}
