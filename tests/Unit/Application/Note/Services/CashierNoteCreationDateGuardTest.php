<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Note\Services;

use App\Application\Note\Policies\CashierNoteAccessGuard;
use App\Application\Note\Services\CashierNoteCreationDateGuard;
use App\Core\IdentityAccess\Actor\ActorAccess;
use App\Core\IdentityAccess\Role\Role;
use App\Core\Shared\Exceptions\DomainException;
use App\Ports\Out\ClockPort;
use App\Ports\Out\IdentityAccess\ActorAccessReaderPort;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CashierNoteCreationDateGuardTest extends TestCase
{
    public function test_kasir_can_create_note_for_today_and_yesterday(): void
    {
        $guard = $this->makeGuard('kasir', '2026-06-15');

        $guard->assertAllowed('actor-1', new DateTimeImmutable('2026-06-15'));
        $guard->assertAllowed('actor-1', new DateTimeImmutable('2026-06-14'));
        $this->addToAssertionCount(1);
    }

    public function test_kasir_cannot_backdate_note_beyond_yesterday(): void
    {
        $guard = $this->makeGuard('kasir', '2026-06-15');

        $this->expectException(DomainException::class);
        $guard->assertAllowed('actor-1', new DateTimeImmutable('2026-06-13'));
    }

    public function test_kasir_cannot_postdate_note_to_future(): void
    {
        $guard = $this->makeGuard('kasir', '2026-06-15');

        $this->expectException(DomainException::class);
        $guard->assertAllowed('actor-1', new DateTimeImmutable('2026-06-16'));
    }

    public function test_admin_can_create_note_for_any_date(): void
    {
        $guard = $this->makeGuard('admin', '2026-06-15');

        $guard->assertAllowed('actor-1', new DateTimeImmutable('2025-01-01'));
        $guard->assertAllowed('actor-1', new DateTimeImmutable('2027-01-01'));
        $this->addToAssertionCount(1);
    }

    private function makeGuard(string $role, string $today): CashierNoteCreationDateGuard
    {
        $actors = new class ($role) implements ActorAccessReaderPort {
            public function __construct(private readonly string $role) {}

            public function findByActorId(string $actorId): ?ActorAccess
            {
                return $actorId === '' ? null : new ActorAccess($actorId, Role::fromString($this->role));
            }
        };

        $clock = new class ($today) implements ClockPort {
            public function __construct(private readonly string $today) {}

            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable($this->today.' 10:00:00');
            }
        };

        return new CashierNoteCreationDateGuard($actors, new CashierNoteAccessGuard(), $clock);
    }
}
