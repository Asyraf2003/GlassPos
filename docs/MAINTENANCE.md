# Aturan kerja GlassPos

- Telusuri perubahan dari rute ke use case, domain dan adapter. Jaga kontrak publik dan izin akses.
- Bedakan pelunasan, uang tunai yang diterima, kembalian dan refund. Periksa dampak pada piutang, stok, biaya, audit dan laporan.
- Pertahankan revisi dan identitas historis. Perubahan master tidak boleh menulis ulang transaksi lama.
- Gunakan Asia/Makassar untuk waktu bisnis. Pertahankan tanggal kalender saat mengubah representasi timestamp.
- Gunakan basis data terisolasi untuk pengujian. Jangan reset, seed atau migrasi data operasional tanpa persetujuan.
