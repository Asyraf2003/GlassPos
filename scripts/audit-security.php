<?php

declare(strict_types=1);

$root = realpath(__DIR__ . '/..');

if ($root === false) {
    fwrite(STDERR, "SECURITY AUDIT: FAILED (unable to resolve project root)\n");
    exit(1);
}

$violations = [];

$addViolation = static function (string $code, string $file, string $detail) use (&$violations): void {
    $violations[] = [
        'code' => $code,
        'file' => $file,
        'detail' => $detail,
    ];
};

$read = static function (string $relativePath) use ($root, $addViolation): string {
    $fullPath = $root . '/' . $relativePath;
    if (! is_file($fullPath)) {
        $addViolation('ANTI-MISSING-CONTROL', $relativePath, 'File kontrol keamanan wajib tidak ditemukan.');

        return '';
    }

    $content = file_get_contents($fullPath);
    if ($content === false) {
        $addViolation('ANTI-MISSING-CONTROL', $relativePath, 'Gagal membaca file kontrol keamanan.');

        return '';
    }

    return $content;
};

$listFiles = static function (string $relativeDir, ?string $suffix = null) use ($root): array {
    $base = $root . '/' . $relativeDir;
    if (! is_dir($base)) {
        return [];
    }

    $rii = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)
    );

    $files = [];
    foreach ($rii as $file) {
        if (! $file->isFile()) {
            continue;
        }
        $path = $file->getPathname();
        if ($suffix !== null && ! str_ends_with($path, $suffix)) {
            continue;
        }
        $files[] = ltrim(str_replace($root, '', $path), '/');
    }

    sort($files);

    return $files;
};

// 1. ANTI-LEGACY-ROUTES: forbid deleted unprotected route files and enforce auth middleware in routes/web/*.php
foreach (['routes/web/product_catalog.php', 'routes/web/procurement.php'] as $forbiddenRouteFile) {
    if (file_exists($root . '/' . $forbiddenRouteFile)) {
        $addViolation('ANTI-LEGACY-ROUTES', $forbiddenRouteFile, 'File route legacy tanpa proteksi tidak boleh ada.');
    }
}

$publicRouteAllowlist = ['routes/web/health.php', 'routes/web/auth.php'];
foreach ($listFiles('routes/web', '.php') as $routeFile) {
    $content = $read($routeFile);
    if (preg_match("#['\"]/notes/create['\"]#", $content) === 1) {
        $addViolation('ANTI-LEGACY-ROUTES', $routeFile, 'Route legacy /notes/create terdeteksi.');
    }
    if (! in_array($routeFile, $publicRouteAllowlist, true) && ! str_contains($content, "'auth'")) {
        $addViolation('ANTI-LEGACY-ROUTES', $routeFile, 'File route non-publik wajib memakai middleware auth.');
    }
}

// 2. ANTI-PROXY-SPOOFING & ANTI-HEADER-REMOVAL
$bootstrapApp = $read('bootstrap/app.php');
foreach (["trustProxies(at: '*')", 'HEADER_X_FORWARDED_HOST', 'HEADER_X_FORWARDED_PREFIX'] as $forbiddenProxyToken) {
    if (str_contains($bootstrapApp, $forbiddenProxyToken)) {
        $addViolation('ANTI-PROXY-SPOOFING', 'bootstrap/app.php', "Konfigurasi proxy tidak aman terdeteksi: {$forbiddenProxyToken}");
    }
}
foreach (['TrustedProxiesConfig', 'ApplySecurityHeaders'] as $requiredBootstrapToken) {
    if (! str_contains($bootstrapApp, $requiredBootstrapToken)) {
        $addViolation('ANTI-HEADER-REMOVAL', 'bootstrap/app.php', "Middleware/config keamanan wajib hilang: {$requiredBootstrapToken}");
    }
}

// 3. ANTI-SSRF (Web Push + DomPDF)
$pushRequest = $read('app/Adapters/In/Http/Requests/PushNotification/StorePushSubscriptionRequest.php');
if (! str_contains($pushRequest, 'PushEndpointUrlPolicy')) {
    $addViolation('ANTI-SSRF', 'app/Adapters/In/Http/Requests/PushNotification/StorePushSubscriptionRequest.php', 'StorePushSubscriptionRequest wajib memakai PushEndpointUrlPolicy.');
}

$pushSender = $read('app/Adapters/Out/PushNotification/WebPushNotificationSenderAdapter.php');
if (! str_contains($pushSender, 'PushEndpointPublicIpGuard')) {
    $addViolation('ANTI-SSRF', 'app/Adapters/Out/PushNotification/WebPushNotificationSenderAdapter.php', 'WebPushNotificationSenderAdapter wajib memvalidasi IP publik via PushEndpointPublicIpGuard.');
}

foreach ($listFiles('app', '.php') as $phpFile) {
    $content = $read($phpFile);
    if (str_contains($content, 'new Dompdf(') && ! preg_match("/set\(\s*'isRemoteEnabled'\s*,\s*false\s*\)/", $content)) {
        $addViolation('ANTI-SSRF', $phpFile, "Dompdf wajib mematikan isRemoteEnabled (false).");
    }
}

// 4. ANTI-XSS & ANTI-CDN-SUPPLY-CHAIN
$shellMiddleware = $read('app/Adapters/In/Http/Middleware/IdentityAccess/ShareAppShellData.php');
if (! str_contains($shellMiddleware, 'JSON_HEX_TAG')) {
    $addViolation('ANTI-XSS', 'app/Adapters/In/Http/Middleware/IdentityAccess/ShareAppShellData.php', 'uiFeedbackJson wajib di-encode dengan JSON_HEX_TAG.');
}

foreach ($listFiles('resources/views', '.blade.php') as $bladeFile) {
    $content = $read($bladeFile);
    if (preg_match('/https?:\/\/(?:cdn\.|unpkg\.com|cdnjs\.cloudflare\.com)/i', $content, $m) === 1) {
        $addViolation('ANTI-CDN-SUPPLY-CHAIN', $bladeFile, "External CDN URL terlarang terdeteksi: {$m[0]}");
    }
    if (preg_match_all('/\{!!(.*?)!!\}/s', $content, $matches)) {
        foreach ($matches[1] as $expr) {
            $trimmed = trim($expr);
            $isSafeUiFeedback = $trimmed === '$uiFeedbackJson ?? \'null\'';
            $isSafeHexJson = str_contains($trimmed, 'json_encode(') && str_contains($trimmed, 'JSON_HEX_TAG');
            if (! $isSafeUiFeedback && ! $isSafeHexJson) {
                $addViolation('ANTI-XSS', $bladeFile, 'Unescaped Blade {!! ... !!} tanpa JSON_HEX_TAG terdeteksi.');
            }
        }
    }
}

foreach ($listFiles('public/assets', '.html') as $demoHtmlFile) {
    $addViolation('ANTI-XSS', $demoHtmlFile, 'File demo HTML statis pihak ketiga di public/assets tidak diizinkan.');
}

// 5. ANTI-UNSAFE-PHP & ANTI-MASS-ASSIGNMENT
$unsafePhpPatterns = [
    '/\b(?:exec|shell_exec|system|passthru|proc_open|popen|eval|unserialize|extract)\s*\(/i' => 'Fungsi PHP berbahaya tidak diizinkan di runtime aplikasi.',
    '/\bModel::unguard\s*\(/i' => 'Model::unguard() membuka celah mass assignment.',
    '/(?:::create|->update|->forceFill)\s*\(\s*\$request->all\(\s*\)\s*\)/i' => 'Jangan meneruskan $request->all() langsung ke Eloquent write.',
];

$runtimePhpFiles = array_merge(
    $listFiles('app', '.php'),
    $listFiles('routes', '.php'),
    $listFiles('config', '.php'),
    ['public/index.php']
);

foreach ($runtimePhpFiles as $phpFile) {
    $content = $read($phpFile);
    foreach ($unsafePhpPatterns as $pattern => $message) {
        if (preg_match($pattern, $content, $m) === 1) {
            $addViolation('ANTI-UNSAFE-PHP', $phpFile, "{$message} ({$m[0]})");
        }
    }
}

// 6. ANTI-ERROR-LEAK in HTTP controllers
foreach ($listFiles('app/Adapters/In/Http/Controllers', '.php') as $controllerFile) {
    $content = $read($controllerFile);
    if (preg_match('/catch\s*\(\s*\\\\?Throwable\s+(\$[A-Za-z_][A-Za-z0-9_]*)\s*\)\s*\{([^}]*)\}/s', $content, $m) === 1) {
        if (str_contains($m[2], $m[1] . '->getMessage()')) {
            $addViolation('ANTI-ERROR-LEAK', $controllerFile, 'Controller menangkap Throwable umum lalu membocorkan $e->getMessage() ke pengguna.');
        }
    }
}

// 7. ANTI-CSV-INJECTION in Excel writers
foreach ([
    'app/Application/Reporting/Exports/TransactionReportExcelTableWriter.php',
    'app/Application/Reporting/Exports/InventoryStockValueReportExcelSnapshotSheetWriter.php',
    'app/Application/Reporting/Exports/InventoryStockValueReportExcelMovementSheetWriter.php',
    'app/Application/Reporting/Exports/ReportWorkbookMetadataWriter.php',
] as $excelWriter) {
    if (! str_contains($read($excelWriter), 'ExcelCellValueSanitizer')) {
        $addViolation('ANTI-CSV-INJECTION', $excelWriter, 'Excel writer wajib menyaring sel via ExcelCellValueSanitizer.');
    }
}

// 8. ANTI-OPEN-REDIRECT
$safeReturn = $read('app/Adapters/In/Http/Support/SafeReturnToUrl.php');
if (! str_contains($safeReturn, "str_starts_with(\$trimmed, '//')")) {
    $addViolation('ANTI-OPEN-REDIRECT', 'app/Adapters/In/Http/Support/SafeReturnToUrl.php', 'SafeReturnToUrl wajib menolak protocol-relative URL (//).');
}
$serviceWorker = $read('public/service-worker.js');
if (! str_contains($serviceWorker, 'safeSameOriginUrl')) {
    $addViolation('ANTI-OPEN-REDIRECT', 'public/service-worker.js', 'Service worker wajib memvalidasi target URL same-origin.');
}

// 9. ANTI-SESSION-DOWNGRADE
$sessionConfig = $read('config/session.php');
if (! str_contains($sessionConfig, "'encrypt'") || ! str_contains($sessionConfig, "'secure'") || ! str_contains($sessionConfig, 'production')) {
    $addViolation('ANTI-SESSION-DOWNGRADE', 'config/session.php', 'config/session.php wajib mengaktifkan default secure & encrypt pada production.');
}

// 10. ANTI-RATE-LIMIT-REMOVAL
$identityProvider = $read('app/Providers/IdentityAccessServiceProvider.php');
if (
    preg_match("/RateLimiter::for\(\s*'web-login'/", $identityProvider) !== 1
    || ! str_contains($identityProvider, 'login:ip:')
    || ! str_contains($identityProvider, 'login:email:')
) {
    $addViolation('ANTI-RATE-LIMIT-REMOVAL', 'app/Providers/IdentityAccessServiceProvider.php', 'Rate limiter berlapis web-login (email+ip, ip, email) hilang.');
}

$infraProvider = $read('app/Providers/InfrastructureServiceProvider.php');
foreach (['health-check', 'report-export', 'direct-upload', 'push-subscription'] as $limiterName) {
    if (preg_match("/RateLimiter::for\(\s*'" . preg_quote($limiterName, '/') . "'/", $infraProvider) !== 1) {
        $addViolation('ANTI-RATE-LIMIT-REMOVAL', 'app/Providers/InfrastructureServiceProvider.php', "Rate limiter wajib '{$limiterName}' tidak terdaftar.");
    }
}

// 11. ANTI-DEPLOY-SECRETS-AND-CORS
$gitignore = $read('.gitignore');
if (! preg_match('/^\/?\.wrangler\/?$/m', $gitignore)) {
    $addViolation('ANTI-DEPLOY-SECRETS', '.gitignore', '.wrangler wajib terdaftar di .gitignore.');
}

$clearTemplate = $read('deploy/cpanel/clear.php.template');
if (str_contains($clearTemplate, '$_GET[')) {
    $addViolation('ANTI-DEPLOY-SECRETS', 'deploy/cpanel/clear.php.template', 'Maintenance entry tidak boleh membaca token/aksi dari $_GET.');
}
foreach (['HTTP_X_DEPLOY_TOKEN', '__DEPLOY_EXPIRES_AT__', 'hash_equals', 'unlink(__FILE__)'] as $requiredClearToken) {
    if (! str_contains($clearTemplate, $requiredClearToken)) {
        $addViolation('ANTI-DEPLOY-SECRETS', 'deploy/cpanel/clear.php.template', "Kontrol keamanan deploy wajib hilang: {$requiredClearToken}");
    }
}

foreach (['scripts/build-cpanel-package.sh', 'scripts/verify-cpanel-package.sh'] as $deployScript) {
    $scriptContent = $read($deployScript);
    foreach (['SESSION_SECURE_COOKIE', 'SESSION_ENCRYPT', 'TRUSTED_PROXIES'] as $envGate) {
        if (! str_contains($scriptContent, $envGate)) {
            $addViolation('ANTI-DEPLOY-SECRETS', $deployScript, "Validasi production env wajib hilang: {$envGate}");
        }
    }
}

foreach ($listFiles('deploy/cloudflare', '.json') as $corsFile) {
    if (str_ends_with($corsFile, '.local.json')) {
        continue;
    }
    $corsContent = $read($corsFile);
    if (str_contains($corsFile, 'private-cors')) {
        if (preg_match('/localhost|127\.0\.0\.1|"AllowedOrigins"\s*:\s*\[\s*"\*"/i', $corsContent) === 1) {
            $addViolation('ANTI-CORS-WILDCARD', $corsFile, 'Kebijakan CORS private R2 produksi tidak boleh memuat localhost, 127.0.0.1, atau wildcard *.');
        }
    } elseif (preg_match('/"PUT"|"POST"|"DELETE"/i', $corsContent) === 1 && preg_match('/"AllowedOrigins"\s*:\s*\[\s*"\*"/i', $corsContent) === 1) {
        $addViolation('ANTI-CORS-WILDCARD', $corsFile, 'Kebijakan CORS media tidak boleh mengizinkan write method dengan wildcard *.');
    }
}

// 12. ANTI-PROD-SEEDER
$defaultSeeder = $read('database/seeders/DefaultSeed/DefaultIdentitySeeder.php');
if (
    ! str_contains($defaultSeeder, "environment(['local', 'testing'])")
    && ! str_contains($defaultSeeder, "environment('production')")
) {
    $addViolation('ANTI-PROD-SEEDER', 'database/seeders/DefaultSeed/DefaultIdentitySeeder.php', 'DefaultIdentitySeeder wajib menolak eksekusi di environment production.');
}

// 13. ANTI-DIRECT-UPLOAD-SPOOF
$presignGateway = $read('app/Adapters/Out/Procurement/SupplierPaymentProofPresignGateway.php');
if (! str_contains($presignGateway, "'ContentLength'")) {
    $addViolation('ANTI-DIRECT-UPLOAD-SPOOF', 'app/Adapters/Out/Procurement/SupplierPaymentProofPresignGateway.php', 'Presigned R2 PUT URL wajib mengikat ContentLength.');
}

// 14. ANTI-AUDIT-DOS
$auditTableRequest = $read('app/Adapters/In/Http/Requests/AuditLog/AuditLogTableQueryRequest.php');
if (! str_contains($auditTableRequest, 'max:250')) {
    $addViolation('ANTI-AUDIT-DOS', 'app/Adapters/In/Http/Requests/AuditLog/AuditLogTableQueryRequest.php', 'AuditLogTableQueryRequest wajib membatasi halaman maksimum (max:250).');
}

// 15. ANTI-CONCURRENCY-RACE
foreach ([
    'app/Adapters/Out/Inventory/DatabaseInventoryMovementReaderAdapter.php',
    'app/Adapters/Out/Procurement/DatabaseSupplierReceiptReversalWriterAdapter.php',
    'app/Adapters/Out/Procurement/DatabaseSupplierPaymentReversalWriterAdapter.php',
    'app/Adapters/Out/EmployeeFinance/DatabaseEmployeeDebtReaderAdapter.php',
] as $lockedAdapter) {
    if (! str_contains($read($lockedAdapter), 'lockForUpdate()')) {
        $addViolation('ANTI-CONCURRENCY-RACE', $lockedAdapter, 'Adapter finansial/stok kritis wajib memakai lockForUpdate().');
    }
}

// 16. ANTI-CASHIER-BACKDATE
$noteFactory = $read('app/Application/Note/Services/CreateTransactionWorkspaceNoteFactory.php');
if (
    ! str_contains($noteFactory, 'CashierNoteCreationDateGuard $dateGuard')
    || str_contains($noteFactory, '?CashierNoteCreationDateGuard')
    || str_contains($noteFactory, '$dateGuard = null')
) {
    $addViolation('ANTI-CASHIER-BACKDATE', 'app/Application/Note/Services/CreateTransactionWorkspaceNoteFactory.php', 'CashierNoteCreationDateGuard wajib di-inject non-nullable (tanpa default null).');
}

if ($violations !== []) {
    fwrite(STDERR, "SECURITY AUDIT: FAILED (" . count($violations) . " violation(s))\n\n");
    foreach ($violations as $violation) {
        fwrite(
            STDERR,
            sprintf(
                "[%s]\n- File   : %s\n- Detail : %s\n\n",
                $violation['code'],
                $violation['file'],
                $violation['detail']
            )
        );
    }
    exit(1);
}

fwrite(STDOUT, "SECURITY AUDIT: OK (16 security gates verified)\n");
exit(0);
