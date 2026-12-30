<?php

declare(strict_types=1);

namespace App\Application\Note\Services\CurrentRevision;

final class CurrentRevisionLinePresentationSupport
{
    public function typeLabel(string $transactionType): string
    {
        return match ($transactionType) {
            'store_stock_sale_only' => 'Produk Toko',
            'service_only' => 'Servis',
            'service_with_store_stock_part' => 'Servis + Sparepart Toko',
            'service_with_external_purchase' => 'Servis + Sparepart Luar',
            default => 'Rincian Nota',
        };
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
