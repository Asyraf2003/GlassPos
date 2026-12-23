<?php

declare(strict_types=1);

namespace Database\Seeders\CreateOnly;

use App\Application\Note\UseCases\CreateNoteRevisionHandler;
use App\Application\Note\UseCases\CreateTransactionWorkspaceHandler;
use App\Ports\Out\IdempotencyRecordPort;
use Database\Seeders\CreateOnly\Support\CreateOnlySeeder;
use Database\Seeders\CreateOnly\Support\CreateOnlyTransactionSeedContext;
use Database\Seeders\CreateOnly\Support\CreateOnlyTransactionSeedIdentity;
use Database\Seeders\CreateOnly\Support\CreateTransactionMonthNormalPayloadFactory;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CreateTransactionMonthNormalSeeder extends CreateOnlySeeder
{
    public function run(CreateTransactionWorkspaceHandler $handler, IdempotencyRecordPort $records, CreateNoteRevisionHandler $revisions): void
    {
        $this->assertLocalOrTesting();

        $context = new CreateOnlyTransactionSeedContext();
        $payloads = (new CreateTransactionMonthNormalPayloadFactory(
            $context->cashierActorId(),
            $context->products(
                profile: 'month-normal',
                limit: 8,
                minimumProducts: 4,
                minimumAvailableQuantity: 20,
            ),
        ))->payloads();

        $created = 0;
        $replayed = 0;

        foreach ($payloads as $payload) {
            $isNew = DB::transaction(function () use ($handler, $records, $revisions, $payload): bool {
                $existing = $records->find($payload['_actor_id'], 'create_transaction_workspace', $payload['idempotency_key']);
                $result = $handler->handle($payload, sourceChannel: 'seed');
                if ($result->isFailure()) {
                    throw new RuntimeException('Create transaction month-normal seed failed: '.$result->message());
                }

                // Only demonstrate edits on a freshly created unpaid note. A replay
                // must preserve any later edits or payments made by the operator.
                if ($existing === null && $payload['idempotency_key'] === CreateOnlyTransactionSeedIdentity::key('month-normal', 28)) {
                    $this->demonstrateEdits($revisions, $result->data()['note']['id'], $payload);
                }

                return $existing === null;
            });

            if ($isNew) {
                $created++;
            } else {
                $replayed++;
            }
        }

        $this->command?->info(sprintf(
            'create-only transaction month-normal notes: planned=%d created=%d replayed=%d',
            count($payloads),
            $created,
            $replayed,
        ));
    }

    private function demonstrateEdits(CreateNoteRevisionHandler $revisions, string $id, array $payload): void
    {
        $admin = DB::table('users')->join('actor_accesses', 'actor_accesses.actor_id', '=', 'users.id')
            ->where('users.email', 'admin@gmail.com')->where('actor_accesses.role', 'admin')->value('users.id');
        if ($admin === null) {
            throw new RuntimeException('Akun admin demo diperlukan untuk contoh revisi nota.');
        }

        $extra = $payload['items'][0];
        $extra['service'] = ['name' => 'Servis ringan seed', 'price_rupiah' => 150000, 'notes' => ''];
        $base = DB::table('note_revisions')->where('note_root_id', $id)->where('revision_number', 1)->value('id');
        foreach ([
            2 => ['Pelanggan menambah servis ringan', [$payload['items'][0], $extra]],
            3 => ['Pelanggan hanya jadi mengambil servis ringan', [$extra]],
        ] as $version => [$reason, $items]) {
            $result = $revisions->handle($id, [
                'base_revision_id' => $base,
                'idempotency_key' => $payload['idempotency_key'].'-v'.$version,
                'reason' => $reason,
                'note' => $payload['note'],
                'items' => $items,
                'inline_payment' => ['decision' => 'skip'],
            ], (string) $admin, sourceChannel: 'seed');
            if ($result->isFailure()) {
                throw new RuntimeException('Contoh revisi nota gagal dibuat. '.$result->message());
            }
            $base = $result->data()['revision_id'];
        }
    }
}
