<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure;

use Tests\TestCase;

final class Wave2SelfHostedAssetsAndCleanupContractTest extends TestCase
{
    public function test_layouts_do_not_load_external_cdn_scripts_or_styles(): void
    {
        $alerts = (string) file_get_contents(resource_path('views/layouts/partials/alerts.blade.php'));
        $auth = (string) file_get_contents(resource_path('views/layouts/auth.blade.php'));
        $footer = (string) file_get_contents(resource_path('views/layouts/partials/footer.blade.php'));

        self::assertStringNotContainsString('cdn.jsdelivr.net', $alerts);
        self::assertStringNotContainsString('cdn.jsdelivr.net', $auth);
        self::assertFileExists(public_path('assets/extensions/sweetalert2/sweetalert2.min.js'));
        self::assertFileExists(public_path('assets/extensions/bootstrap-icons/font/bootstrap-icons.min.css'));
        self::assertStringContainsString('rel="noopener noreferrer"', $footer);
    }

    public function test_legacy_unescaped_js_blade_and_demo_html_files_are_removed(): void
    {
        foreach ([
            public_path('assets/static/js/pages/cashier-note-add-rows.js'),
            public_path('assets/static/js/pages/admin-expense-create.js'),
            public_path('assets/static/js/pages/cashier-note-workspace.js'),
            public_path('assets/static/js/pages/cashier-note-create.js'),
            resource_path('views/cashier/notes/partials/create-script.blade.php'),
            public_path('assets/extensions/rater-js/example/index.html'),
            public_path('assets/extensions/toastify-js/index.html'),
        ] as $removedPath) {
            self::assertFileDoesNotExist($removedPath);
        }
    }

    public function test_service_worker_enforces_same_origin_navigation_guard(): void
    {
        $sw = (string) file_get_contents(public_path('service-worker.js'));

        self::assertStringContainsString('safeSameOriginUrl', $sw);
        self::assertStringContainsString('resolved.origin !== baseOrigin', $sw);
    }
}
