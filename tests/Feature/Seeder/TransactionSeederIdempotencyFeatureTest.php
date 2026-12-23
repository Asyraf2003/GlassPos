<?php

declare(strict_types=1);

namespace Tests\Feature\Seeder;

use App\Adapters\Out\Audit\AuditNoteTargets;
use App\Application\ServiceCatalog\UseCases\CreateServiceCatalogItemHandler;
use Carbon\CarbonImmutable;
use Database\Seeders\CreateOnly\CreateAuditBaselineSeeder;
use Database\Seeders\CreateOnly\CreateInventorySeeder;
use Database\Seeders\CreateOnly\CreateMasterDenseWeekSeeder;
use Database\Seeders\CreateOnly\CreatePayrollDisbursementSeeder;
use Database\Seeders\CreateOnly\CreateServicePackageSeeder;
use Database\Seeders\CreateOnly\CreateMasterBasicSeeder;
use Database\Seeders\CreateOnly\CreateTransactionMonthNormal100MSeeder;
use Database\Seeders\CreateOnly\CreateTransactionMonthNormalSeeder;
use Database\Seeders\CreateOnly\CreateTransactionWeekSeeder;
use Database\Seeders\CreateOnly\CreateUserSeeder;
use Database\Seeders\CreateOnly\Support\CreateOnlyTransactionSeedContext;
use Database\Seeders\CreateOnly\Support\CreateOnlyTransactionSeedIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TransactionSeederIdempotencyFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_weekly_transaction_seed_replays_without_payload_drift_after_stock_out(): void
    {
        CarbonImmutable::setTestNow('2026-09-01 08:00:00');
        $this->seedTransactionDependencies();

        $this->seed(CreateTransactionWeekSeeder::class);

        $firstStock = $this->stockSnapshot();
        $firstHashes = $this->idempotencyHashes('seed-create-transaction-week-v2-2026-09-%');

        $this->assertSame(6, $this->weeklyNoteCount());
        $this->assertCount(6, $firstHashes);
        $this->assertSame(19, $firstStock['prod-basic-001'] ?? null);

        $this->seed(CreateTransactionWeekSeeder::class);

        $this->assertSame(6, $this->weeklyNoteCount());
        $this->assertSame($firstStock, $this->stockSnapshot());
        $this->assertSame($firstHashes, $this->idempotencyHashes('seed-create-transaction-week-v2-2026-09-%'));
    }

    public function test_weekly_packages_payroll_and_cashier_audit_survive_replay_without_processing_other_actions(): void
    {
        app(CreateServiceCatalogItemHandler::class)->handle('Jasa manual', 12000, null, 'transaction_workspace');
        $steps = [
            CreateUserSeeder::class,
            CreateMasterBasicSeeder::class,
            CreateMasterDenseWeekSeeder::class,
            CreateInventorySeeder::class,
            CreateServicePackageSeeder::class,
            CreatePayrollDisbursementSeeder::class,
            CreateTransactionWeekSeeder::class,
            CreateAuditBaselineSeeder::class,
        ];
        $this->seed($steps);
        $logs = DB::table('audit_logs')->orderBy('id')->pluck('context', 'id')->all();
        $stock = $this->stockSnapshot();
        $this->seed($steps);

        $this->assertSame($stock, $this->stockSnapshot());
        $this->assertSame($logs, DB::table('audit_logs')->orderBy('id')->pluck('context', 'id')->all());
        $this->assertDatabaseCount('service_product_templates', 12);
        $this->assertDatabaseCount('service_product_template_lines', 24);
        $this->assertDatabaseCount('payroll_disbursements', 6);
        $users = DB::table('audit_event_snapshots')->where('payload_json', 'like', '%admin@gmail.com%')->first();
        $this->assertNotNull($users);
        $this->assertStringNotContainsString('password', $users->payload_json);
        $this->assertStringNotContainsString('remember_token', $users->payload_json);
        $this->assertDatabaseHas('audit_outbox', ['source_channel' => 'transaction_workspace', 'status' => 'pending']);
        $this->assertDatabaseMissing('audit_outbox', ['source_channel' => 'seed', 'status' => 'pending']);
        $this->assertSame(12, DB::table('audit_events')->where('event_name', 'service_product_template_created')->count());
        $cashier = (new CreateOnlyTransactionSeedContext())->cashierActorId();
        $initial = DB::table('note_revisions')->where('revision_number', 1)->pluck('id', 'note_root_id');
        foreach (['transaction_workspace_created' => 6, 'payment_allocated' => 5] as $event => $expected) {
            $rows = DB::table('audit_logs')->where('event', $event)->pluck('context');
            $this->assertCount($expected, $rows);
            foreach ($rows as $json) {
                $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                $this->assertSame($cashier, $data['actor_id']);
                $this->assertSame('kasir', $data['actor_role']);
                $this->assertSame('seed', $data['source_channel']);
                $this->assertSame($initial[$data['note_id']], $data['revision_id']);
            }
        }

        $legacy = ['source' => 'audit_logs', 'entity_type' => 'note', 'entity_id' => $initial->keys()->first(),
            'actor_id' => null, 'context' => []];
        [$create, $payment] = app(AuditNoteTargets::class)->attach([
            $legacy + ['event' => 'transaction_workspace_created'],
            $legacy + ['event' => 'payment_allocated'],
        ]);
        $this->assertSame($cashier, $create['actor_id']);
        $this->assertSame('Nota v1', $create['note_label']);
        $this->assertNull($payment['actor_id']);
        $this->assertSame('Buka nota', $payment['note_label']);
    }

    public function test_month_normal_transaction_seed_replays_after_weekly_prerequisite_without_product_pool_drift(): void
    {
        CarbonImmutable::setTestNow('2026-09-01 08:00:00');
        $this->seed([
            CreateUserSeeder::class,
            CreateMasterBasicSeeder::class,
            CreateMasterDenseWeekSeeder::class,
            CreateInventorySeeder::class,
        ]);

        $this->seed(CreateTransactionWeekSeeder::class);
        $stockAfterWeekly = $this->stockSnapshot();
        $this->assertSame(19, $stockAfterWeekly['prod-basic-001'] ?? null);

        $this->seed(CreateTransactionMonthNormalSeeder::class);
        $this->seed(CreateTransactionMonthNormal100MSeeder::class);

        $firstStock = $this->stockSnapshot();
        $firstHashes = $this->idempotencyHashes('seed-create-transaction-month-normal-v2-2026-09-%');

        $this->assertSame(6, $this->weeklyNoteCount());
        $this->assertSame(28, $this->monthlyNormalNoteCount());
        $this->assertCount(28, $firstHashes);

        $this->seed([
            CreateTransactionWeekSeeder::class,
            CreateTransactionMonthNormalSeeder::class,
            CreateTransactionMonthNormal100MSeeder::class,
        ]);

        $this->assertDatabaseCount('notes', 124);
        $this->assertSame(28, $this->monthlyNormalNoteCount());
        $demo = DB::table('notes')->where('customer_name', 'Seed Customer Bulanan 028')->first();
        $this->assertSame(3, (int) $demo->latest_revision_number);
        $this->assertSame(150000, (int) $demo->total_rupiah);
        $totals = DB::table('note_revisions')->where('note_root_id', $demo->id)
            ->orderBy('revision_number')->pluck('grand_total_rupiah')->all();
        $this->assertSame([600000, 750000, 150000], $totals);
        $this->assertSame(2, DB::table('audit_outbox')->where('event_name', 'note_revision_created')
            ->where('source_channel', 'seed')->where('actor_role', 'admin')->count());
        $this->assertSame($firstStock, $this->stockSnapshot());
        $this->assertSame($firstHashes, $this->idempotencyHashes('seed-create-transaction-month-normal-v2-2026-09-%'));
    }

    public function test_transaction_seed_identity_changes_with_active_month(): void
    {
        CarbonImmutable::setTestNow('2026-09-15 12:00:00');
        $september = CreateOnlyTransactionSeedIdentity::key('week', 1);

        CarbonImmutable::setTestNow('2026-10-15 12:00:00');
        $october = CreateOnlyTransactionSeedIdentity::key('week', 1);

        $this->assertSame('seed-create-transaction-week-v2-2026-09-0001', $september);
        $this->assertSame('seed-create-transaction-week-v2-2026-10-0001', $october);
        $this->assertNotSame($september, $october);
    }

    public function test_transaction_seed_actor_is_bound_to_cashier_fixture_identity(): void
    {
        $this->seed(CreateUserSeeder::class);

        $adminId = (string) DB::table('users')->where('email', 'admin@gmail.com')->value('id');
        $cashierId = (string) DB::table('users')->where('email', 'kasir@gmail.com')->value('id');

        DB::table('actor_accesses')->where('actor_id', $adminId)->update(['role' => 'kasir']);

        $this->assertSame($cashierId, (new CreateOnlyTransactionSeedContext())->cashierActorId());
    }

    private function seedTransactionDependencies(): void
    {
        $this->seed([
            CreateUserSeeder::class,
            CreateMasterBasicSeeder::class,
            CreateInventorySeeder::class,
        ]);
    }

    private function weeklyNoteCount(): int
    {
        return DB::table('notes')
            ->where('customer_name', 'like', 'Seed Customer Mingguan %')
            ->count();
    }

    private function monthlyNormalNoteCount(): int
    {
        return DB::table('notes')
            ->where('customer_name', 'like', 'Seed Customer Bulanan %')
            ->count();
    }

    /** @return array<string, int> */
    private function stockSnapshot(): array
    {
        return DB::table('product_inventory')
            ->orderBy('product_id')
            ->pluck('qty_on_hand', 'product_id')
            ->map(static fn (mixed $qty): int => (int) $qty)
            ->all();
    }

    /** @return array<string, string> */
    private function idempotencyHashes(string $keyLike): array
    {
        return DB::table('idempotency_records')
            ->where('operation', 'create_transaction_workspace')
            ->where('idempotency_key', 'like', $keyLike)
            ->orderBy('idempotency_key')
            ->pluck('request_hash', 'idempotency_key')
            ->map(static fn (mixed $hash): string => (string) $hash)
            ->all();
    }
}
