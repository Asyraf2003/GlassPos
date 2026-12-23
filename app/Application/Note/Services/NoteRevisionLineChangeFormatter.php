<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Core\Note\Revision\NoteRevisionLineSnapshot;

final class NoteRevisionLineChangeFormatter
{
    public function __construct(
        private readonly NoteRevisionLineSnapshotLabelResolver $labels,
    ) {}

    public function describe(NoteRevisionLineSnapshot $line): string
    {
        $payload = $line->payload();
        $parts = [];
        if ($line->serviceLabel() !== null) {
            $parts[] = $line->serviceLabel();
        }
        foreach ($payload['store_stock_lines'] ?? [] as $part) {
            $name = $part['product_name_snapshot'] ?? $part['product_label'] ?? $part['product_name']
                ?? $part['product_nama_barang'] ?? $part['product_id'] ?? 'Produk';
            $parts[] = $this->part($name, $part);
        }
        foreach ($payload['external_purchase_lines'] ?? [] as $part) {
            $parts[] = $this->part($part['cost_description'] ?? $part['description'] ?? 'Pembelian luar', $part);
        }

        return $parts === [] ? $this->labels->resolve($line) : implode(' · ', $parts);
    }

    private function part(string $name, array $part): string
    {
        return $name.' × '.($part['qty'] ?? '?');
    }
}
