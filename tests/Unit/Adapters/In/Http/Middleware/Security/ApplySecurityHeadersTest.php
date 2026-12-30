<?php

declare(strict_types=1);

namespace Tests\Unit\Adapters\In\Http\Middleware\Security;

use App\Adapters\In\Http\Middleware\Security\ApplySecurityHeaders;
use App\Adapters\In\Http\Support\ContentSecurityPolicyBuilder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

final class ApplySecurityHeadersTest extends TestCase
{
    public function test_it_applies_security_headers_and_csp_to_responses(): void
    {
        $middleware = new ApplySecurityHeaders(new ContentSecurityPolicyBuilder());
        $request = Request::create('https://arbiconbengkel.my.id/login', 'GET');

        $response = $middleware->handle($request, static fn (): Response => new Response('ok', 200));

        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        self::assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        self::assertStringContainsString('camera=(self)', (string) $response->headers->get('Permissions-Policy'));
        self::assertStringContainsString("default-src 'self'", (string) $response->headers->get('Content-Security-Policy'));
        self::assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy'));
        self::assertStringContainsString('max-age=31536000', (string) $response->headers->get('Strict-Transport-Security'));
    }

    public function test_it_applies_private_no_store_cache_control_for_authenticated_requests(): void
    {
        $middleware = new ApplySecurityHeaders(new ContentSecurityPolicyBuilder());
        $request = Request::create('http://localhost/admin/dashboard', 'GET');
        $request->setUserResolver(static fn (): object => (object) ['id' => 1]);

        $response = $middleware->handle($request, static fn (): Response => new Response('secret', 200));

        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        self::assertSame('no-cache', $response->headers->get('Pragma'));
        self::assertNull($response->headers->get('Strict-Transport-Security'));
    }
}
