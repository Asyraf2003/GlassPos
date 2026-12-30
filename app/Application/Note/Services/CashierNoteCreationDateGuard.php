<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Application\Note\Policies\CashierNoteAccessGuard;
use App\Core\Shared\Exceptions\DomainException;
use App\Ports\Out\ClockPort;
use App\Ports\Out\IdentityAccess\ActorAccessReaderPort;
use DateTimeImmutable;

final class CashierNoteCreationDateGuard
{
    public function __construct(
        private readonly ActorAccessReaderPort $actors,
        private readonly CashierNoteAccessGuard $cashierGuard,
        private readonly ClockPort $clock,
    ) {}

    public function assertAllowed(?string $actorId, DateTimeImmutable $transactionDate): void
    {
        $normalizedActorId = trim((string) $actorId);

        if ($normalizedActorId === '') {
            return;
        }

        $actor = $this->actors->findByActorId($normalizedActorId);

        if ($actor === null || ! $actor->isKasir()) {
            return;
        }

        if (! $this->cashierGuard->allowsDate($transactionDate->format('Y-m-d'), $this->clock->now())) {
            throw new DomainException('Kasir hanya dapat membuat nota untuk tanggal hari ini atau kemarin.');
        }
    }
}
