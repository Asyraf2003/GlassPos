<?php

declare(strict_types=1);

namespace Tests\Unit\Adapters\In\Http\Support;

use App\Adapters\In\Http\Support\TrustedProxiesConfig;
use PHPUnit\Framework\TestCase;

final class TrustedProxiesConfigTest extends TestCase
{
    public function test_it_rejects_empty_and_wildcard_proxy_values(): void
    {
        self::assertNull(TrustedProxiesConfig::resolve(null));
        self::assertNull(TrustedProxiesConfig::resolve(''));
        self::assertNull(TrustedProxiesConfig::resolve('   '));
        self::assertNull(TrustedProxiesConfig::resolve('*'));
        self::assertNull(TrustedProxiesConfig::resolve('*, '));
    }

    public function test_it_accepts_remote_addr_and_explicit_ip_or_cidr_lists(): void
    {
        self::assertSame('REMOTE_ADDR', TrustedProxiesConfig::resolve('REMOTE_ADDR'));
        self::assertSame('REMOTE_ADDR', TrustedProxiesConfig::resolve(' remote_addr '));
        self::assertSame(
            ['173.245.48.0/20', '103.21.244.0/22'],
            TrustedProxiesConfig::resolve('173.245.48.0/20, 103.21.244.0/22, *'),
        );
    }
}
