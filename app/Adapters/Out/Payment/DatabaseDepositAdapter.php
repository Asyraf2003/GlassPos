<?php

declare(strict_types=1);

namespace App\Adapters\Out\Payment;

use App\Ports\Out\Payment\DepositPort;
use Illuminate\Support\Facades\DB;

final class DatabaseDepositAdapter implements DepositPort
{
    public function record(string $noteId, int $amount): void
    {
        DB::table('note_deposits')->insert(['note_id' => $noteId, 'amount_rupiah' => $amount]);
    }

    public function amount(string $noteId): int
    {
        return (int) DB::table('note_deposits')->where('note_id', $noteId)->value('amount_rupiah');
    }

    public function retained(string $noteId): array
    {
        return DB::table('service_cancellations')->where('note_id', $noteId)
            ->pluck('retained_rupiah', 'work_item_id')->map(fn ($value) => (int) $value)->all();
    }

    public function cancel(string $noteId, string $itemId, string $date, int $retained, int $waived): void
    {
        DB::table('service_cancellations')->insert([
            'note_id' => $noteId, 'work_item_id' => $itemId, 'cancelled_on' => $date,
            'retained_rupiah' => $retained, 'waived_rupiah' => $waived,
        ]);
    }
}
