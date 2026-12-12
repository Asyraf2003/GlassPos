# Struktur GlassPos

- `app/Adapters/In` menerima permintaan. `app/Application` mengatur use case dan transaksi.
- `app/Core` memuat aturan domain. `app/Ports` mendefinisikan kontrak akses data dan layanan.
- `app/Adapters/Out` menangani penyimpanan dan integrasi. `app/Providers` mengikat implementasi ke kontrak.

## Batas laporan

Di GlassPos, **reporting diposisikan sebagai read model atas data domain final**.
Modul reporting bukan sumber kebenaran utama domain. Contohnya, laporan biaya operasional
membaca expense entries. Perbaiki kesalahan transaksi di modul pemiliknya.
