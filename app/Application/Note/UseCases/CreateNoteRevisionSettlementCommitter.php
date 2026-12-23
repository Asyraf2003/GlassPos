<?php

declare(strict_types=1);

namespace App\Application\Note\UseCases;

use App\Application\Note\Services\AutoSettleNoteRevisionSurplusRefund;
use App\Application\Note\Services\BuildCreateNoteRevisionSettlement;
use App\Core\Note\Revision\NoteRevision;
use DateTimeImmutable;

final class CreateNoteRevisionSettlementCommitter
{
    public function __construct(
        private readonly BuildCreateNoteRevisionSettlement $settlements,
        private readonly CreateNoteRevisionCommitter $committer,
        private readonly AutoSettleNoteRevisionSurplusRefund $autoSurplusRefund,
    ) {
    }

    public function commit(
        string $revisionId,
        string $noteRootId,
        string $parentRevisionId,
        int $grossTotalRupiah,
        ?string $actorId,
        string $reason,
        NoteRevision $revision,
        DateTimeImmutable $createdAt,
        string $sourceChannel = 'transaction_workspace',
    ): CreateNoteRevisionResult {
        $settlement = $this->settlements->build(
            sprintf('%s-settlement', $revisionId),
            $revisionId,
            $noteRootId,
            $grossTotalRupiah,
            $createdAt,
        );

        $result = $this->committer->commit(
            $noteRootId,
            $parentRevisionId,
            $actorId,
            $reason,
            $revision,
            $settlement,
            $sourceChannel,
        );

        $this->autoSurplusRefund->settle(
            $settlement,
            $actorId,
            $reason,
            $createdAt,
        );

        if ($result->isSuccess() && $settlement->surplusRupiah > 0) {
            return CreateNoteRevisionResult::success(
                $result->data() + ['revision_refunded_rupiah' => $settlement->surplusRupiah],
                'Revisi tersimpan. Pengembalian Rp'.number_format($settlement->surplusRupiah, 0, ',', '.').' tercatat.',
            );
        }

        return $result;
    }
}
