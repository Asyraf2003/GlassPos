<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure;

use App\Adapters\In\Http\Requests\AuditLog\AuditLogTableQueryRequest;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class Wave3HardeningContractTest extends TestCase
{
    public function test_health_route_is_stateless_and_throttled(): void
    {
        $route = Route::getRoutes()->getByName('health');

        self::assertNotNull($route);
        self::assertContains(StartSession::class, $route->excludedMiddleware());
        self::assertContains('throttle:health-check', $route->gatherMiddleware());
    }

    public function test_audit_log_query_caps_page_to_prevent_memory_dos(): void
    {
        $request = AuditLogTableQueryRequest::create('/admin/audit-logs/table', 'GET');
        $rules = $request->rules();

        self::assertContains('max:250', $rules['page']);
    }

    public function test_report_exports_and_direct_uploads_and_push_routes_are_throttled(): void
    {
        $routes = Route::getRoutes();

        self::assertContains('throttle:report-export', $routes->getByName('admin.reports.transaction_summary.export_pdf')->gatherMiddleware());
        self::assertContains('throttle:report-export', $routes->getByName('admin.reports.transaction_summary.export_excel')->gatherMiddleware());
        self::assertContains('throttle:direct-upload', $routes->getByName('admin.procurement.supplier-payment-proofs.direct-upload.prepare')->gatherMiddleware());
        self::assertContains('throttle:direct-upload', $routes->getByName('admin.procurement.supplier-payment-proofs.direct-upload.finalize')->gatherMiddleware());
        self::assertContains('throttle:push-subscription', $routes->getByName('push-notifications.subscriptions.store')->gatherMiddleware());
    }

    public function test_employee_and_payroll_controllers_do_not_catch_raw_throwable_into_ui(): void
    {
        $controllers = [
            app_path('Adapters/In/Http/Controllers/Admin/Employee/StoreEmployeeController.php'),
            app_path('Adapters/In/Http/Controllers/Admin/Employee/UpdateEmployeeController.php'),
            app_path('Adapters/In/Http/Controllers/Admin/EmployeeDebt/StoreEmployeeDebtController.php'),
            app_path('Adapters/In/Http/Controllers/Admin/EmployeeDebt/StoreEmployeeDebtAdjustmentController.php'),
            app_path('Adapters/In/Http/Controllers/Admin/EmployeeDebt/StoreEmployeeDebtPaymentController.php'),
            app_path('Adapters/In/Http/Controllers/Admin/EmployeeDebt/StoreEmployeeDebtPaymentReversalController.php'),
            app_path('Adapters/In/Http/Controllers/Admin/Payroll/StorePayrollController.php'),
            app_path('Adapters/In/Http/Controllers/Admin/Payroll/StorePayrollReversalController.php'),
        ];

        foreach ($controllers as $path) {
            $source = (string) file_get_contents($path);
            self::assertStringNotContainsString('catch (Throwable', $source, "Raw Throwable catch leaked in {$path}");
        }
    }
}
