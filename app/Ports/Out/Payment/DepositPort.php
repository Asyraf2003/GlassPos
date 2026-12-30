<?php

declare(strict_types=1);

namespace App\Ports\Out\Payment;

interface DepositPort
{
    public function record(string $noteId, int $amount): void;

    public function amount(string $noteId): int;

    /** @return array<string,int> */
    public function retained(string $noteId): array;

    public function cancel(string $noteId, string $itemId, string $date, int $retained, int $waived): void;
}
