<?php

declare(strict_types=1);

namespace Tests\Unit\Adapters\In\Http\Support;

use App\Adapters\In\Http\Support\SafeReturnToUrl;
use PHPUnit\Framework\TestCase;

final class SafeReturnToUrlTest extends TestCase
{
    public function test_it_allows_exact_relative_or_same_origin_url_with_query(): void
    {
        $abs = 'https://arbiconbengkel.my.id/admin/procurement/supplier-invoices/create';
        $rel = '/admin/procurement/supplier-invoices/create';

        self::assertSame($rel, SafeReturnToUrl::resolve($rel, $abs, $rel));
        self::assertSame($rel.'?draft=1', SafeReturnToUrl::resolve($rel.'?draft=1', $abs, $rel));
        self::assertSame($rel.'?from=product', SafeReturnToUrl::resolve($abs.'?from=product', $abs, $rel));
    }

    public function test_it_rejects_foreign_hosts_path_suffixes_and_scheme_relative_urls(): void
    {
        $abs = 'https://arbiconbengkel.my.id/admin/procurement/supplier-invoices/create';
        $rel = '/admin/procurement/supplier-invoices/create';

        foreach ([
            'https://evil.example.com/admin/procurement/supplier-invoices/create',
            '//evil.example.com/admin/procurement/supplier-invoices/create',
            '/admin/procurement/supplier-invoices/create/../../logout',
            '/admin/procurement/supplier-invoices/create-other',
            'https://user@arbiconbengkel.my.id/admin/procurement/supplier-invoices/create',
            "https://arbiconbengkel.my.id/admin/procurement/supplier-invoices/create\r\nSet-Cookie: a=b",
        ] as $invalid) {
            self::assertNull(SafeReturnToUrl::resolve($invalid, $abs, $rel), "Expected null for {$invalid}");
        }
    }
}
