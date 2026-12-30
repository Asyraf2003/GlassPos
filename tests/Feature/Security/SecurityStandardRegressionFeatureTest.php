<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Adapters\In\Http\Middleware\IdentityAccess\EnsureAdminPageAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class SecurityStandardRegressionFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_registered_route_meets_auth_rbac_csrf_and_throttle_standards(): void
    {
        $publicUriAllowlist = ['/', 'health', 'login', 'up', 'storage/{path}'];

        /** @var LaravelRoute $route */
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            $methods = array_values(array_diff($route->methods(), ['HEAD']));
            $middleware = $route->gatherMiddleware();

            if (! in_array($uri, $publicUriAllowlist, true)) {
                $this->assertContains(
                    'auth',
                    $middleware,
                    "Route [{$uri}] wajib memakai middleware auth."
                );
            }

            if (str_starts_with($uri, 'admin/')) {
                $hasAdminGuard = in_array('admin.page', $middleware, true)
                    || in_array(EnsureAdminPageAccess::class, $middleware, true);

                $this->assertTrue(
                    $hasAdminGuard,
                    "Route admin [{$uri}] wajib memakai guard admin.page."
                );
            }

            $isMutating = array_intersect($methods, ['POST', 'PUT', 'PATCH', 'DELETE']) !== [];
            if ($isMutating && $uri !== 'storage/{path}') {
                $this->assertContains(
                    'web',
                    $middleware,
                    "Route mutasi [{$uri}] wajib berada di middleware group web (CSRF)."
                );
            }

            if ($uri === 'login' && in_array('POST', $methods, true)) {
                $this->assertContains('throttle:web-login', $middleware);
            }
            if ($uri === 'health') {
                $this->assertContains('throttle:health-check', $middleware);
            }
            if (str_contains($uri, '/export.pdf') || str_contains($uri, '/export.xlsx')) {
                $this->assertContains('throttle:report-export', $middleware);
            }
            if (str_contains($uri, 'supplier-payment-proof-uploads/prepare') || str_contains($uri, 'supplier-payment-proof-uploads/{uploadIntentId}/finalize')) {
                $this->assertContains('throttle:direct-upload', $middleware);
            }
            if (str_starts_with($uri, 'push-notifications/')) {
                $this->assertContains('throttle:push-subscription', $middleware);
            }
        }
    }

    public function test_deleted_legacy_unprotected_routes_return_404(): void
    {
        $this->post('/products', [])->assertNotFound();
        $this->put('/products/prod-1', [])->assertNotFound();
        $this->post('/procurement/supplier-invoices', [])->assertNotFound();
        $this->post('/procurement/supplier-invoices/inv-1/receive', [])->assertNotFound();
        $this->post('/notes/create', [])->assertNotFound();
    }

    public function test_responses_include_hardened_security_headers_and_authenticated_no_store(): void
    {
        $guestResponse = $this->get(route('login'));
        $guestResponse->assertOk();
        $guestResponse->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $guestResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $guestResponse->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertNotEmpty($guestResponse->headers->get('Content-Security-Policy'));
        $this->assertNotEmpty($guestResponse->headers->get('Permissions-Policy'));

        $this->loginAsAuthorizedAdmin();
        $adminResponse = $this->get(route('admin.dashboard'));
        $adminResponse->assertOk();

        $cacheControl = strtolower((string) $adminResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
    }

    public function test_health_endpoint_is_stateless_and_rate_limited(): void
    {
        RateLimiter::clear('health-check');
        DB::table('sessions')->delete();

        $first = $this->get('/health');
        $first->assertOk();
        $this->assertSame([], $first->headers->getCookies());
        $this->assertDatabaseCount('sessions', 0);

        for ($i = 2; $i <= 60; $i++) {
            $this->get('/health')->assertOk();
        }

        $this->get('/health')->assertStatus(429);
    }

    public function test_audit_log_table_rejects_excessive_page_numbers(): void
    {
        $this->loginAsAuthorizedAdmin();

        $this->getJson(route('admin.audit-logs.table', ['page' => 251]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['page']);

        $this->getJson(route('admin.audit-logs.table', ['page' => 1]))
            ->assertOk();
    }

    public function test_push_subscription_blocks_ssrf_urls_and_cross_user_takeover(): void
    {
        $userA = $this->loginAsAuthorizedAdmin();

        foreach ([
            'http://127.0.0.1/push',
            'https://169.254.169.254/latest/meta-data',
            'https://internal.local/push',
            'https://attacker.example.com/push',
        ] as $badEndpoint) {
            $this->postJson(route('push-notifications.subscriptions.store'), [
                'endpoint' => $badEndpoint,
                'keys' => [
                    'p256dh' => str_repeat('A', 65),
                    'auth' => str_repeat('B', 22),
                ],
                'content_encoding' => 'aes128gcm',
            ])->assertStatus(422);
        }

        $sharedEndpoint = 'https://fcm.googleapis.com/fcm/send/owner-a-security-test';

        $this->postJson(route('push-notifications.subscriptions.store'), [
            'endpoint' => $sharedEndpoint,
            'keys' => [
                'p256dh' => str_repeat('A', 65),
                'auth' => str_repeat('B', 22),
            ],
            'content_encoding' => 'aes128gcm',
        ])->assertOk();

        $this->loginAsKasir();

        $this->postJson(route('push-notifications.subscriptions.store'), [
            'endpoint' => $sharedEndpoint,
            'keys' => [
                'p256dh' => str_repeat('C', 65),
                'auth' => str_repeat('D', 22),
            ],
            'content_encoding' => 'aes128gcm',
        ])->assertStatus(403);

        $this->assertDatabaseHas('push_subscriptions', [
            'endpoint' => $sharedEndpoint,
            'user_id' => $userA->getAuthIdentifier(),
        ]);
    }
}
