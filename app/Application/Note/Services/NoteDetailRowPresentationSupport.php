<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Core\Note\WorkItem\WorkItem;

final class NoteDetailRowPresentationSupport
{
    public function __construct(
        private readonly NoteDetailRowPrimaryLabelResolver $primaryLabels,
        private readonly NoteDetailRowSubtitleBuilder $subtitles,
    ) {}

    public function typeLabel(WorkItem $item): string
    {
        return match ($item->transactionType()) {
            WorkItem::TYPE_STORE_STOCK_SALE_ONLY => 'Produk Toko',
            WorkItem::TYPE_SERVICE_ONLY => 'Servis',
            WorkItem::TYPE_SERVICE_WITH_STORE_STOCK_PART => 'Servis + Sparepart Toko',
            WorkItem::TYPE_SERVICE_WITH_EXTERNAL_PURCHASE => 'Servis + Sparepart Luar',
            default => 'Rincian Nota',
        };
    }

    public function lineLabel(WorkItem $item): string
    {
        return $this->primaryLabels->resolve($item);
    }

    public function lineSubtitle(WorkItem $item): ?string
    {
        return $this->subtitles->resolve($item);
    }

    public function refundPreviewLabel(int $storeStockCount, int $externalPurchaseCount): string
    {
        if ($storeStockCount > 0 && $externalPurchaseCount > 0) {
            return 'Periksa jumlah uang yang dikembalikan.';
        }

        if ($storeStockCount > 0) {
            return 'Barang akan kembali ke stok toko.';
        }

        if ($externalPurchaseCount > 0) {
            return 'Pembelian luar tidak mengubah stok toko.';
        }

        return 'Uang kembali sesuai pembayaran yang diterima.';
    }
}
