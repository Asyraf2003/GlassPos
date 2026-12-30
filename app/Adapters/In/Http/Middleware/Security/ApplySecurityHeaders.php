<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Middleware\Security;

use App\Adapters\In\Http\Support\ContentSecurityPolicyBuilder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ApplySecurityHeaders
{
    public function __construct(
        private readonly ContentSecurityPolicyBuilder $csp,
    ) {}

    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()', false);

        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->csp->build());
        }

        if ($request->isSecure() && ! $headers->has('Strict-Transport-Security')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($request->user() !== null && ! str_contains(strtolower((string) $headers->get('Cache-Control', '')), 'no-store')) {
            $headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
            $headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
