<?php

declare(strict_types=1);

namespace Tests\Unit\Core\PushNotification;

use App\Core\PushNotification\PushEndpointUrlPolicy;
use App\Core\Shared\Exceptions\DomainException;
use PHPUnit\Framework\TestCase;

final class PushEndpointUrlPolicyTest extends TestCase
{
    public function test_it_allows_official_https_web_push_endpoints(): void
    {
        self::assertTrue(PushEndpointUrlPolicy::isAllowed('https://fcm.googleapis.com/fcm/send/abc123'));
        self::assertTrue(PushEndpointUrlPolicy::isAllowed('https://updates.push.services.mozilla.com/wpush/v2/xyz'));
        self::assertTrue(PushEndpointUrlPolicy::isAllowed('https://web.push.apple.com/QAbc'));
        self::assertTrue(PushEndpointUrlPolicy::isAllowed('https://wns2-sg2p.notify.windows.com/w/?token=1'));
        self::assertTrue(PushEndpointUrlPolicy::isAllowed('https://fcm.googleapis.com:443/fcm/send/abc'));
    }

    public function test_it_rejects_ssrf_and_non_allowlisted_endpoints(): void
    {
        $blocked = [
            'http://fcm.googleapis.com/fcm/send/abc',
            'http://127.0.0.1/admin',
            'https://127.0.0.1/admin',
            'http://169.254.169.254/latest/meta-data/',
            'https://10.0.0.5/internal',
            'https://[::1]/internal',
            'https://evil.example.com/hook',
            'https://fcm.googleapis.com.evil.com/send',
            'https://user:pass@fcm.googleapis.com/fcm/send/abc',
            'https://fcm.googleapis.com:8443/fcm/send/abc',
            'file:///etc/passwd',
            '',
        ];

        foreach ($blocked as $endpoint) {
            self::assertFalse(PushEndpointUrlPolicy::isAllowed($endpoint), "Expected rejected: {$endpoint}");
        }
    }

    public function test_assert_allowed_throws_domain_exception_for_blocked_url(): void
    {
        $this->expectException(DomainException::class);
        PushEndpointUrlPolicy::assertAllowed('http://169.254.169.254/latest/meta-data/');
    }
}
