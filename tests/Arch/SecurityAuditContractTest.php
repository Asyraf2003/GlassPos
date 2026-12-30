<?php

declare(strict_types=1);

namespace Tests\Arch;

use PHPUnit\Framework\TestCase;

final class SecurityAuditContractTest extends TestCase
{
    public function test_security_audit_script_passes(): void
    {
        $command = PHP_BINARY . ' scripts/audit-security.php 2>&1';

        $output = [];
        $exitCode = 1;

        exec($command, $output, $exitCode);

        $this->assertSame(
            0,
            $exitCode,
            "Security audit failed:\n" . implode("\n", $output)
        );

        $this->assertContains('SECURITY AUDIT: OK (16 security gates verified)', $output);
    }
}
