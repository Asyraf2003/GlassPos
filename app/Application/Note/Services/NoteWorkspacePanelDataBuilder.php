<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Application\Note\Services\CurrentRevision\CurrentRevisionDetailRowMapper;
use App\Application\Note\Services\CurrentRevision\CurrentRevisionRowSettlementProjector;
use App\Ports\Out\Note\NoteReaderPort;

final class NoteWorkspacePanelDataBuilder
{
    public function __construct(
        private readonly NoteCurrentRevisionResolver $currentRevision,
        private readonly ServiceCancellation $cancellations,
        private readonly NoteReaderPort $notes,
        private readonly CurrentRevisionRowSettlementProjector $settlements,
        private readonly CurrentRevisionDetailRowMapper $rows,
        private readonly NoteWorkspacePanelPayloadFactory $payloads,
    ) {}

    public function build(string $noteId): ?array
    {
        $normalized = trim($noteId);

        if ($normalized === '') {
            return null;
        }

        $revision = $this->currentRevision->resolveOrFail($normalized);
        $lines = $revision->lines();

        $settlements = $this->settlements->build($revision->noteRootId(), $lines);
        $rows = $this->rows->map($lines, $settlements);
        $note = $this->notes->getById($normalized);
        $preview = $note ? $this->cancellations->preview($note, $settlements) : [];
        foreach ($rows as $i => $row) {
            $amounts = $preview[$row['id']] ?? null;
            if (($settlements[$row['id']]['settlement_label'] ?? '') === 'refund') {
                $rows[$i]['status'] = 'canceled';
                $rows[$i]['refund_preview_label'] = 'Rincian sudah dibatalkan.';
            } elseif ($amounts !== null && $row['line_status'] !== 'refund') {
                $rows[$i]['can_refund'] = true;
                $rows[$i]['refund_impact']['refund_amount_rupiah'] = $amounts['refund'];
                $rows[$i]['refund_preview_label'] = 'Untuk barang Rp'.number_format($amounts['retained'], 0, ',', '.')
                    .'. Uang kembali Rp'.number_format($amounts['refund'], 0, ',', '.').'.';
            }
        }

        // Snapshot values remain history; cancelled roots have no current row rights.
        if ($note?->isCancelled()) {
            $rows = array_map(static fn (array $row): array => array_replace($row, [
                'status' => 'canceled', 'line_status' => 'canceled', 'settlement_label' => 'Dibatalkan',
                'outstanding_rupiah' => 0, 'can_edit' => false, 'can_pay' => false,
                'can_refund' => false, 'can_correct_service_only' => false,
            ]), $rows);
        }

        return $this->payloads->build(
            $revision->noteRootId(),
            $revision->customerName(),
            $revision->customerPhone(),
            $revision->transactionDate()->format('Y-m-d'),
            $revision->grandTotalRupiah(),
            $rows,
        );
    }
}
