<?php

declare(strict_types=1);

namespace App\Application\Reporting\Services;

final class ReportTemporalContext
{
    public static function description(string $report, array $filters): string
    {
        $cutoff = (string) ($filters['date_to'] ?? '');

        return match ($report) {
            'TransactionReport' => 'Nilai nota dan sisa tagihan dihitung sampai '.$cutoff.'. Uang masuk dan keluar per hari ada di Buku Kas Transaksi.',
            'ServicePackageProfit', 'ServicePackageProfitBreakdown', 'ServicePackageProfitBreakdownReport' => 'Harga mengikuti nota sampai '.$cutoff.'. Servis yang batal tidak memberi bagian mekanik. Modal barang yang tidak kembali tetap mengurangi laba toko.',
            'EmployeeDebtReport' => 'Mode as-of: saldo membawa kasbon sebelum periode; pembayaran, penyesuaian dan reversal dibatasi sampai '.$cutoff.'. Aktivitas periode dipisahkan dari saldo awal dan akhir.',
            'SupplierPayableReport' => $cutoff === ''
                ? 'Mode current: seluruh faktur non-void dan pembayaran aktif saat ini, tanpa filter bulan pengiriman. Jatuh tempo hanya menentukan urgensi.'
                : 'Mode as-of per '.$cutoff.': saldo membawa faktur sebelum periode. Versi, void dan reversal setelah cutoff tidak mengubah posisi historis. Faktur legacy tanpa versi memakai tanggal pengiriman sebagai basis; receipt/qty adalah penerimaan bruto sampai cutoff.',
            'InventoryStockValueReport' => 'Stok dihitung dari barang masuk dan keluar sampai '.$cutoff.'. Nama dan batas stok mengikuti data barang saat ini.',
            'PayrollReport' => 'Flow pencairan pada periode, dengan status reversal sampai akhir periode. Reversal setelah cutoff tidak menghapus periode lama; reversal tidak dianggap sebagai uang masuk.',
            'OperationalExpenseReport' => 'Flow biaya bertanggal dalam periode, dengan status penghapusan sampai akhir periode. Penghapusan setelah cutoff tidak menghapus periode lama dan bukan bukti uang masuk.',
            'OperationalProfitReport' => 'Uang masuk dan keluar mengikuti tanggal pembayaran. Modal barang dihitung saat stok berubah.',
            'TransactionCashLedger' => 'Pembayaran dan pengembalian uang mengikuti tanggal uang berpindah, termasuk untuk nota dari bulan sebelumnya.',
            default => 'Periode aktivitas dan posisi mengikuti label metrik.',
        };
    }
}
