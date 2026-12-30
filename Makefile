.DEFAULT_GOAL := help

include mk/push.mk
include mk/hexagonal.mk
include mk/audit.mk

APP_NAME ?= glasspos-cpanel
APP_DIR_NAME ?= glasspos
PUBLIC_DIR_NAME ?= public_html
DEPLOY_DIR ?= deploy-package
SITE_URL ?= https://arbiconbengkel.my.id
ENV_FILE ?= .env.production
DEPLOY_SYNC_R2 ?= 1
R2_ASSET_BASE ?=

.PHONY: deploy deploy-sync-assets smoke-r2-supplier-payment-proof
deploy: deploy-sync-assets
	@APP_NAME="$(APP_NAME)" \
	APP_DIR_NAME="$(APP_DIR_NAME)" \
	PUBLIC_DIR_NAME="$(PUBLIC_DIR_NAME)" \
	DEPLOY_DIR="$(DEPLOY_DIR)" \
	SITE_URL="$(SITE_URL)" \
	ENV_FILE="$(ENV_FILE)" \
	bash scripts/build-cpanel-package.sh

deploy-sync-assets:
	@DEPLOY_DIR="$(DEPLOY_DIR)" \
	ENV_FILE="$(ENV_FILE)" \
	DEPLOY_SYNC_R2="$(DEPLOY_SYNC_R2)" \
	R2_ASSET_BASE="$(R2_ASSET_BASE)" \
	bash scripts/sync-deploy-public-assets.sh

smoke-r2-supplier-payment-proof:
	@test "$$RUN_REAL_R2_SUPPLIER_PROOF_SMOKE" = "1" || \
		(echo "ERROR: set RUN_REAL_R2_SUPPLIER_PROOF_SMOKE=1 for this real-R2 gate." >&2; exit 2)
	php artisan test tests/Smoke/Procurement/RealR2SupplierPaymentProofDirectUploadSmokeTest.php

push:
	@$(MAKE) git-push

pushc: push
	@clear

# >>> docs targets >>>
.PHONY: docs-help help

help:
	@echo "GlassPos · Perintah dari direktori proyek"
	@echo ""
	@echo "Mulai di database demo lokal"
	@echo "  make migrate              Terapkan migrasi yang belum berjalan"
	@echo "  make semua                Isi data lengkap dengan 34 nota dan 12 paket servis"
	@echo "  make dev                  Jalankan server pengembangan"
	@echo ""
	@echo "Data contoh"
	@echo "  make transaksi            Siapkan 34 nota untuk pengujian kasir"
	@echo "  make paket-service        Siapkan 12 paket servis"
	@echo "  make seed-help            Lihat pilihan per modul dan uji beban"
	@echo ""
	@echo "Pengujian dan pemeriksaan"
	@echo "  make verify               PHPStan, aturan kode, JavaScript dan Pest"
	@echo "  make test                 Semua tes Pest"
	@echo "  make test-unit            Tes unit"
	@echo "  make test-feature         Tes fitur"
	@echo "  make test-frontend        Tes JavaScript"
	@echo "  make test-report          Tes laporan"
	@echo "  make test-stock           Tes persediaan"
	@echo "  make test-arch            Tes batas arsitektur"
	@echo "  make verify-service-product-template  Periksa alur jasa dan paket"
	@echo "  make audit-hex            Periksa dependensi antarlapisan"
	@echo "  make audit-security       Periksa gerbang standar keamanan aplikasi & deploy"
	@echo "  make audit-contract       Periksa batas baris, aturan Blade, dan standar keamanan"
	@echo "  make audit-git            Buat laporan repositori"
	@echo "  make docs-help            Baca struktur dan aturan pemeliharaan"
	@echo ""
	@echo "Perintah yang mengubah data atau mengirim perubahan"
	@echo "  make rollback             Batalkan kelompok migrasi terakhir"
	@echo "  make reset-db             Hapus seluruh tabel dan migrasikan ulang"
	@echo "  make push                 Commit semua perubahan dan push cabang aktif"
	@echo "  make deploy               Sinkronkan aset ke R2 dan buat paket cPanel"
	@echo "  make deploy DEPLOY_SYNC_R2=0          Buat paket tanpa sinkronisasi R2"
	@echo "  make deploy R2_ASSET_BASE=<sha>       Pilih commit acuan untuk aset"
	@echo "  make smoke-r2-supplier-payment-proof  Uji unggah R2 privat dengan izin eksplisit"

docs-help:
	@cat docs/BLUEPRINT.md docs/MAINTENANCE.md
# <<< docs targets <<<


include mk/seed.mk

.PHONY: verify-service-product-template
verify-service-product-template:
	php -l routes/web/admin_service_catalog.php
	php -l routes/web/admin_service_product_templates.php
	php -l app/Application/ServiceCatalog/Services/ServiceCatalogAdminPageData.php
	php -l app/Application/ServiceProductTemplate/Services/ServiceProductTemplateAdminPageData.php
	@for file in app/Adapters/In/Http/Controllers/Admin/ServiceCatalog/*.php; do php -l "$$file"; done
	@for file in app/Adapters/In/Http/Controllers/Admin/ServiceProductTemplate/*.php; do php -l "$$file"; done
	php -l tests/Feature/ServiceCatalog/AdminServiceCatalogManagementFeatureTest.php
	php -l tests/Feature/ServiceProductTemplate/AdminServiceProductTemplateNavigationFeatureTest.php
	php -l tests/Feature/ServiceProductTemplate/AdminServiceProductTemplateManagementFeatureTest.php
	php artisan route:list | rg "admin.services|admin.service-product-templates|cashier.notes.products.lookup|cashier.notes.services"
	php artisan view:clear
	php artisan test \
		tests/Feature/ServiceCatalog/AdminServiceCatalogManagementFeatureTest.php \
		tests/Feature/ServiceProductTemplate/AdminServiceProductTemplateNavigationFeatureTest.php \
		tests/Feature/ServiceProductTemplate/AdminServiceProductTemplateManagementFeatureTest.php \
		tests/Feature/Database/ServiceProductTemplateFoundationMigrationTest.php \
		tests/Feature/ServiceProductTemplate/ServiceProductTemplateLookupReaderFeatureTest.php \
		tests/Feature/Note/CashierProductLookupServiceProductTemplateFeatureTest.php \
		tests/Feature/Note/CashierWorkspaceServiceProductTemplateAutofillContractFeatureTest.php \
		tests/Feature/Note/CashierWorkspaceServiceProductTemplateMinimumContractFeatureTest.php \
		tests/Feature/Note/ProductLookupPerformanceFeatureTest.php \
		tests/Feature/Note/CreateTransactionWorkspaceTemplateContractFeatureTest.php \
		tests/Feature/Note/CreateTransactionWorkspaceServiceStoreStockFeatureTest.php \
		tests/Feature/Note/CreateTransactionWorkspacePackageAllocationAuditFeatureTest.php \
		tests/Feature/Note/ServiceCatalogEndpointFeatureTest.php
