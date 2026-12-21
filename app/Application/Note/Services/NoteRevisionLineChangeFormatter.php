<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Core\Note\Revision\NoteRevisionLineSnapshot;

final class NoteRevisionLineChangeFormatter
{
    public function __construct(
        private readonly NoteRevisionLineSnapshotLabelResolver $labels,
    ) {
    }

    public function addedText(int $lineNo, NoteRevisionLineSnapshot $line): string
    {
        return 'Rincian ' . $lineNo . ' ditambahkan: ' . $this->signature($line);
    }

    public function changedText(int $lineNo, NoteRevisionLineSnapshot $before, NoteRevisionLineSnapshot $after): string
    {
        return 'Rincian ' . $lineNo . ': ' . $this->signature($before) . ' → ' . $this->signature($after);
    }

    public function removedText(int $lineNo, NoteRevisionLineSnapshot $line): string
    {
        return 'Rincian ' . $lineNo . ' dihapus: ' . $this->signature($line);
    }

    public function signature(NoteRevisionLineSnapshot $line): string
    {
        $payload = $line->payload();
        $parts = [];
        foreach ($payload['store_stock_lines'] ?? [] as $part) {
            $parts[] = ($part['product_name_snapshot'] ?? $part['product_id'] ?? 'Produk').' × '.($part['qty'] ?? '?');
        }
        foreach ($payload['external_purchase_lines'] ?? [] as $part) {
            $parts[] = ($part['cost_description'] ?? 'Pembelian luar').' × '.($part['qty'] ?? '?');
        }
        $label = $this->labels->resolve($line);
        if ($parts !== []) {
            $label = ($line->serviceLabel() !== null ? $label.' · ' : '').implode(', ', $parts);
        }

        return sprintf(
            '%s [%s • Rp%s]',
            $label,
            $line->status(),
            number_format($line->subtotalRupiah(), 0, ',', '.')
        );
    }
}
