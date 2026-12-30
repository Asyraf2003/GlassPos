<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Support;

final class ContentSecurityPolicyBuilder
{
    public function build(): string
    {
        $assetOrigins = $this->configuredOrigins([
            config('app.asset_url'),
            config('filesystems.disks.r2_public.url'),
        ]);

        $connectOrigins = array_values(array_unique(array_merge(
            $this->configuredOrigins([
                config('filesystems.disks.r2_private.endpoint'),
                config('filesystems.disks.r2_public.endpoint'),
            ]),
            ['https://*.r2.cloudflarestorage.com'],
        )));

        $assetList = $assetOrigins === [] ? '' : ' '.implode(' ', $assetOrigins);
        $connectList = ' '.implode(' ', $connectOrigins);

        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "frame-src 'self'",
            "object-src 'none'",
            "script-src 'self' 'unsafe-inline'{$assetList}",
            "style-src 'self' 'unsafe-inline'{$assetList}",
            "img-src 'self' data: blob:{$assetList}",
            "font-src 'self' data:{$assetList}",
            "connect-src 'self'{$connectList}",
            "worker-src 'self'",
            "manifest-src 'self'{$assetList}",
        ]);
    }

    /**
     * @param list<mixed> $urls
     * @return list<string>
     */
    private function configuredOrigins(array $urls): array
    {
        $origins = [];

        foreach ($urls as $url) {
            if (! is_string($url)) {
                continue;
            }

            $origin = $this->extractOrigin($url);

            if ($origin !== null) {
                $origins[] = $origin;
            }
        }

        return array_values(array_unique($origins));
    }

    private function extractOrigin(string $url): ?string
    {
        $trimmed = trim($url);

        if ($trimmed === '') {
            return null;
        }

        $parts = parse_url($trimmed);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || str_contains($host, '<')) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.(int) $parts['port'] : '';

        return $scheme.'://'.$host.$port;
    }
}
