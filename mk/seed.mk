# Jalankan prasyarat berurutan, lalu audit dan proyeksi satu kali.
seed_master := User MasterBasic MasterDenseWeek
seed_stock := $(seed_master) Inventory
seed_finance := SupplierProcurement SupplierPayment OperationalExpense EmployeeDebt EmployeeDebtPayment EmployeeDebtAdjustment PayrollDisbursement
seed_month := $(seed_master) MasterDenseYear Inventory ServicePackage $(seed_finance) TransactionWeek TransactionMonthNormal

user: seed_steps := User
master: seed_steps := $(seed_master)
inventory: seed_steps := $(seed_stock)
paket-service: seed_steps := $(seed_stock) ServicePackage
procurement: seed_steps := $(seed_stock) SupplierProcurement SupplierPayment
expense: seed_steps := $(seed_master) OperationalExpense
karyawan: seed_steps := $(seed_master) EmployeeDebt EmployeeDebtPayment EmployeeDebtAdjustment PayrollDisbursement
transaksi: seed_steps := $(seed_stock) ServicePackage TransactionWeek TransactionMonthNormal
seed-weekly: seed_steps := $(seed_stock) ServicePackage $(seed_finance) TransactionWeek
semua: seed_steps := $(seed_month)
seed-load-real: seed_steps := $(seed_month) TransactionMonthNormal100M
seed-load-peak: seed_steps := $(seed_month) TransactionMonthPeak500M
seed-load-stress: seed_steps := $(seed_month) TransactionMonthStress8B
seed-load-10x: seed_steps := $(seed_month) TransactionMonthStress10B

seed_targets := user master inventory paket-service procurement expense karyawan transaksi seed-weekly semua \
                seed-load-real seed-load-peak seed-load-stress seed-load-10x audit-baseline
.PHONY: $(seed_targets) seed-help seed-create-default

$(seed_targets):
	@set -e; for step in $(seed_steps) AuditBaseline; do \
		php artisan db:seed --class="Database\\Seeders\\CreateOnly\\Create$${step}Seeder"; \
	done
	php artisan projection:rebuild-indexes all

seed-create-default:
	php artisan db:seed
	php artisan projection:rebuild-indexes all

seed-help:
	@echo "GlassPos · Data contoh untuk lingkungan local dan testing"
	@echo "Jalankan make migrate terlebih dahulu pada database demo kosong."
	@echo ""
	@echo "  make semua                Data bulanan lengkap, 34 nota dan 12 paket servis"
	@echo "  make seed-weekly          Contoh ringkas dengan 6 nota dan 12 paket servis"
	@echo "  make transaksi            Fokus kasir, 34 nota beserta data pendukung"
	@echo "  make paket-service        12 paket servis dengan 2 produk per paket"
	@echo "  make user                 Akun demo admin dan kasir"
	@echo "  make master               Akun, produk, jasa, pemasok, karyawan dan kategori"
	@echo "  make inventory            Data master dan stok awal"
	@echo "  make procurement          Pengadaan dan pembayaran pemasok"
	@echo "  make expense              Biaya operasional"
	@echo "  make karyawan             Utang, pembayaran, penyesuaian dan gaji"
	@echo "  make audit-baseline       Lengkapi audit dan perbarui daftar dari data yang ada"
	@echo ""
	@echo "Setelah make semua atau make transaksi, buka Seed Customer Bulanan 028 sebagai admin."
	@echo "Contoh v1, v2 dan v3 hanya dibuat pada nota baru. Edit lama tetap tersimpan."
	@echo ""
	@echo "Contoh terpisah tanpa transaksi"
	@echo "  make seed-create-default  Data enam bulan tanpa nota, setara php artisan db:seed dan rebuild"
	@echo ""
	@echo "Uji beban di luar 34 nota dasar, gunakan satu database terpisah per profil"
	@echo "  make seed-load-real       Tambah 90 nota"
	@echo "  make seed-load-peak       Tambah 280 nota"
	@echo "  make seed-load-stress     Tambah 3.200 nota"
	@echo "  make seed-load-10x        Tambah 4.000 nota"
