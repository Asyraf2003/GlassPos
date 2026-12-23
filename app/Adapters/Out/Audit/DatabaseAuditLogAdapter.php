<?php

declare(strict_types=1);

namespace App\Adapters\Out\Audit;

use App\Ports\Out\AuditLogPort;
use App\Ports\Out\IdentityAccess\ActorAccessReaderPort;
use Illuminate\Support\Facades\DB;

final class DatabaseAuditLogAdapter implements AuditLogPort
{
    public function __construct(private readonly ActorAccessReaderPort $actors) {}

    /**
     * @param array<string, mixed> $context
     */
    public function record(string $event, array $context = []): void
    {
        // Capture the role at write time. A later change in permissions must not
        // change who appears to have performed an earlier operation.
        $actorId = $context['actor_id'] ?? $context['performed_by_actor_id'] ?? null;
        if (is_string($actorId) && $actorId !== '' && ! isset($context['actor_role']) && ! isset($context['role'])) {
            $context['actor_role'] = $this->actors->findByActorId($actorId)?->role()->value();
        }

        DB::table('audit_logs')->insert([
            'event' => $event,
            'context' => json_encode($context, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }
}
