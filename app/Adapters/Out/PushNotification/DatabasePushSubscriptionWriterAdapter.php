<?php

declare(strict_types=1);

namespace App\Adapters\Out\PushNotification;

use App\Application\PushNotification\DTO\PushSubscriptionData;
use App\Core\Shared\Exceptions\DomainException;
use App\Ports\Out\PushNotification\PushSubscriptionWriterPort;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class DatabasePushSubscriptionWriterAdapter implements PushSubscriptionWriterPort
{
    public function upsert(PushSubscriptionData $subscription): void
    {
        $endpoint = $this->required($subscription->endpoint, 'Endpoint push wajib diisi.');
        $publicKey = $this->required($subscription->publicKey, 'Public key push wajib diisi.');
        $authToken = $this->required($subscription->authToken, 'Auth token push wajib diisi.');
        $contentEncoding = $this->required($subscription->contentEncoding, 'Content encoding push wajib diisi.');
        $now = now()->format('Y-m-d H:i:s');
        $endpointHash = hash('sha256', $endpoint);

        $existing = DB::table('push_subscriptions')
            ->where('endpoint_hash', $endpointHash)
            ->first(['user_id', 'expired_at']);

        if ($existing !== null && (int) $existing->user_id !== $subscription->userId && $existing->expired_at === null) {
            throw new DomainException('Endpoint push sedang terdaftar pada akun lain.');
        }

        DB::table('push_subscriptions')->updateOrInsert(
            ['endpoint_hash' => $endpointHash],
            [
                'user_id' => $subscription->userId,
                'endpoint' => $endpoint,
                'public_key' => $publicKey,
                'auth_token' => $authToken,
                'content_encoding' => $contentEncoding,
                'user_agent' => $subscription->userAgent,
                'last_seen_at' => $now,
                'expired_at' => null,
                'last_failure_status' => null,
                'last_failure_reason' => null,
                'updated_at' => $now,
                'created_at' => DB::raw('COALESCE(created_at, '.DB::getPdo()->quote($now).')'),
            ],
        );
    }

    public function deleteForUserEndpoint(int $userId, string $endpoint): void
    {
        $normalizedEndpoint = $this->required($endpoint, 'Endpoint push wajib diisi.');

        DB::table('push_subscriptions')
            ->where('user_id', $userId)
            ->where('endpoint_hash', hash('sha256', $normalizedEndpoint))
            ->delete();
    }

    public function markExpiredByEndpoint(string $endpoint, ?int $failureStatus, ?string $failureReason): void
    {
        $normalizedEndpoint = $this->required($endpoint, 'Endpoint push wajib diisi.');
        $now = now()->format('Y-m-d H:i:s');

        DB::table('push_subscriptions')
            ->where('endpoint_hash', hash('sha256', $normalizedEndpoint))
            ->update([
                'expired_at' => $now,
                'last_failure_status' => $failureStatus,
                'last_failure_reason' => $this->shortReason($failureReason),
                'updated_at' => $now,
            ]);
    }

    private function required(string $value, string $message): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            throw new InvalidArgumentException($message);
        }

        return $trimmed;
    }

    private function shortReason(?string $reason): ?string
    {
        $trimmed = $reason === null ? '' : trim($reason);

        return $trimmed === '' ? null : substr($trimmed, 0, 255);
    }
}
