<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Reverse Proxies
    |--------------------------------------------------------------------------
    |
    | Explicit comma-separated proxy IPs/CIDRs, or "REMOTE_ADDR" when behind
    | a single reverse proxy controlled by the host. Wildcard "*" is ignored
    | so callers cannot spoof X-Forwarded-* headers when hitting origin.
    |
    */
    'trusted_proxies' => env('TRUSTED_PROXIES'),
];
