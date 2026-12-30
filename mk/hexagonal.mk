.PHONY: dev lint fmt test test-compact test-unit test-domain test-feature test-report test-audit test-integration test-money test-stock test-arch audit-hex audit-security migrate rollback reset-db coverage ci check verify audit-lines audit-blade audit-contract

dev:
	php artisan serve

lint:
	./vendor/bin/phpstan analyze --memory-limit=-1

fmt:
	./vendor/bin/pint

test:
	php -d memory_limit=-1 vendor/bin/pest

test-compact:
	php -d memory_limit=-1 vendor/bin/pest --compact

test-unit:
	php artisan test tests/Unit

test-domain:
	php artisan test tests/Unit/Core

test-feature:
	php artisan test tests/Feature

test-report:
	php artisan test tests/Feature/Reporting

test-audit:
	php artisan test tests/Feature/IdentityAccess/EnableAdminTransactionCapabilityFeatureTest.php tests/Feature/IdentityAccess/DisableAdminTransactionCapabilityFeatureTest.php

test-integration:
	php artisan test tests/Feature

test-money:
	php artisan test tests/Unit/Core/Shared/ValueObjects/MoneyTest.php

test-stock:
	php artisan test tests/Feature/Inventory

test-arch:
	php artisan test tests/Arch

audit-hex:
	php scripts/audit-hex.php

migrate:
	php artisan migrate

rollback:
	php artisan migrate:rollback

reset-db:
	php artisan migrate:fresh

coverage:
	php artisan test --coverage

audit-lines:
	@php scripts/audit-line-count.php

audit-blade:
	@php scripts/audit-blade-no-php.php

audit-security:
	@php scripts/audit-security.php

audit-contract: audit-lines audit-blade audit-security
	@echo "Contract audit passed."

check: audit-hex audit-security test

# Gerbang Verifikasi Utama (Test + Lint + Contract Audit)
verify: lint audit-contract test-frontend test-compact

# Alias untuk CI sesuai DoD 3.3
ci: verify

.PHONY: test-frontend test-browser-live-search
test-frontend:
	node --test tests/Frontend/*.test.cjs

test-browser-live-search:
	node scripts/test-live-search-pages.mjs
