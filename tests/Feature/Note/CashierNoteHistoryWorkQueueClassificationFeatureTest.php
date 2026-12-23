<?php

declare(strict_types=1);

namespace Tests\Feature\Note;

use App\Adapters\Out\Note\Queries\CashierNoteHistoryTableQuery;
use App\Core\Note\Note\Note;
use App\Core\Note\WorkItem\WorkItem;
use App\Ports\Out\IdentityAccess\AdminTransactionCapabilityStatePort;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CashierNoteHistoryWorkQueueClassificationFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_unfinished_filter_contains_only_notes_with_financial_outstanding(): void
    {
        $this->seedProjectedNote('unpaid-done', 100000, 0, Note::STATE_OPEN, WorkItem::STATUS_DONE);
        $this->seedProjectedNote('partial-done', 100000, 60000, Note::STATE_OPEN, WorkItem::STATUS_DONE);
        $this->seedProjectedNote('paid-open-work', 100000, 100000, Note::STATE_CLOSED, WorkItem::STATUS_OPEN);
        $this->seedProjectedNote('paid-done', 100000, 100000, Note::STATE_CLOSED, WorkItem::STATUS_DONE);

        $result = app(CashierNoteHistoryTableQuery::class)->get(['bucket' => 'unfinished']);
        $items = collect($result['items'])->keyBy('note_id');

        self::assertSame('unfinished', $result['filters']['bucket']);
        self::assertEqualsCanonicalizing(['unpaid-done', 'partial-done'], $items->keys()->all());
        self::assertSame('Sisa tagihan', $items['unpaid-done']['focus_status_label']);
        self::assertSame('Sisa tagihan', $items['partial-done']['focus_status_label']);
        self::assertArrayNotHasKey('paid-open-work', $items->all());
        self::assertArrayNotHasKey('paid-done', $items->all());
    }

    public function test_refunded_notes_remain_visible_in_history_but_not_in_payment_filters(): void
    {
        $closedAt = date('Y-m-d').' 15:00:00';
        $this->seedProjectedNote('paid-done', 100000, 100000, Note::STATE_CLOSED, WorkItem::STATUS_DONE, closedAt: $closedAt);
        $this->seedProjectedNote('paid-open-work', 100000, 100000, Note::STATE_CLOSED, WorkItem::STATUS_OPEN, closedAt: $closedAt);
        $this->seedProjectedNote('refunded-terminal', 100000, 0, Note::STATE_REFUNDED, WorkItem::STATUS_OPEN, closedAt: $closedAt);
        $this->seedProjectedNote('canceled-work', 100000, 100000, Note::STATE_CLOSED, WorkItem::STATUS_CANCELED, closedAt: $closedAt);

        $query = app(CashierNoteHistoryTableQuery::class);
        self::assertEqualsCanonicalizing(['paid-done', 'paid-open-work', 'canceled-work'], array_column($query->get(['bucket' => 'completed'])['items'], 'note_id'));
        self::assertSame([], $query->get(['bucket' => 'unfinished'])['items']);
        $result = $query->get([]);
        $items = collect($result['items'])->keyBy('note_id');

        self::assertEqualsCanonicalizing(['paid-done', 'paid-open-work', 'refunded-terminal', 'canceled-work'], $items->keys()->all());
        self::assertSame('Belum Selesai: 1 • Selesai: 0 • Batal: 0', $items['paid-open-work']['work_status_label']);
        self::assertSame('Dikembalikan', $items['refunded-terminal']['domain_status_label']);
        self::assertTrue($items['refunded-terminal']['can_edit']);
        self::assertNotNull($items['refunded-terminal']['edit_url']);
        self::assertSame('Ada pekerjaan batal', $items['canceled-work']['domain_status_label']);
        self::assertTrue($items['canceled-work']['can_edit']);
    }

    public function test_search_is_scoped_inside_selected_bucket(): void
    {
        $this->seedProjectedNote('needle-unfinished', 50000, 0, Note::STATE_OPEN, WorkItem::STATUS_DONE, 'Needle Customer');
        $this->seedProjectedNote(
            'needle-completed',
            50000,
            50000,
            Note::STATE_CLOSED,
            WorkItem::STATUS_DONE,
            'Needle Customer',
            closedAt: date('Y-m-d').' 14:00:00',
        );

        $unfinished = app(CashierNoteHistoryTableQuery::class)->get(['bucket' => 'unfinished', 'search' => 'Needle']);
        $completed = app(CashierNoteHistoryTableQuery::class)->get(['bucket' => 'completed', 'search' => 'Needle']);

        self::assertSame(['needle-unfinished'], array_column($unfinished['items'], 'note_id'));
        self::assertSame(['needle-completed'], array_column($completed['items'], 'note_id'));
    }

    public function test_pagination_total_and_pages_are_calculated_after_bucket_classification(): void
    {
        foreach (range(1, 11) as $number) {
            $this->seedProjectedNote('unfinished-'.$number, 10000, 0, Note::STATE_OPEN, WorkItem::STATUS_DONE);
        }
        $this->seedProjectedNote('completed-only', 10000, 10000, Note::STATE_CLOSED, WorkItem::STATUS_DONE);

        $secondPage = app(CashierNoteHistoryTableQuery::class)->get(['bucket' => 'unfinished', 'page' => 2]);

        self::assertSame(11, $secondPage['pagination']['total']);
        self::assertSame(2, $secondPage['pagination']['last_page']);
        self::assertSame(1, count($secondPage['items']));
        self::assertNotContains('completed-only', array_column($secondPage['items'], 'note_id'));
    }

    public function test_same_transaction_date_is_ordered_by_created_at_newest_first(): void
    {
        $this->seedProjectedNote(
            'zzz-oldest-id',
            10000,
            0,
            Note::STATE_OPEN,
            WorkItem::STATUS_DONE,
            createdAt: date('Y-m-d').' 08:00:00',
        );
        $this->seedProjectedNote(
            'mmm-middle-id',
            10000,
            0,
            Note::STATE_OPEN,
            WorkItem::STATUS_DONE,
            createdAt: date('Y-m-d').' 12:00:00',
        );
        $this->seedProjectedNote(
            'aaa-newest-id',
            10000,
            0,
            Note::STATE_OPEN,
            WorkItem::STATUS_DONE,
            createdAt: date('Y-m-d').' 16:00:00',
        );

        $result = app(CashierNoteHistoryTableQuery::class)->get([]);

        self::assertSame(
            ['aaa-newest-id', 'mmm-middle-id', 'zzz-oldest-id'],
            array_column($result['items'], 'note_id'),
        );
    }

    public function test_old_outstanding_debt_remains_in_unfinished_focus_without_date_window(): void
    {
        $oldDate = date('Y-m-d', strtotime('-21 days'));
        $this->seedProjectedNote(
            'old-outstanding-debt',
            500000,
            149000,
            Note::STATE_OPEN,
            WorkItem::STATUS_DONE,
            transactionDate: $oldDate,
            createdAt: $oldDate.' 09:00:00',
        );

        $result = app(CashierNoteHistoryTableQuery::class)->get([]);

        self::assertSame(['old-outstanding-debt'], array_column($result['items'], 'note_id'));
        self::assertSame('Rp 351.000', $result['items'][0]['outstanding_text']);
    }

    public function test_financially_settled_today_is_completed_even_when_work_remains_open(): void
    {
        $oldDate = date('Y-m-d', strtotime('-10 days'));
        $this->seedProjectedNote(
            'old-settled-today-open-work',
            100000,
            100000,
            Note::STATE_CLOSED,
            WorkItem::STATUS_OPEN,
            transactionDate: $oldDate,
            createdAt: $oldDate.' 08:00:00',
            closedAt: date('Y-m-d').' 15:00:00',
        );

        $unfinished = app(CashierNoteHistoryTableQuery::class)->get(['bucket' => 'unfinished']);
        $completed = app(CashierNoteHistoryTableQuery::class)->get(['bucket' => 'completed']);

        self::assertNotContains('old-settled-today-open-work', array_column($unfinished['items'], 'note_id'));
        self::assertSame(['old-settled-today-open-work'], array_column($completed['items'], 'note_id'));
        self::assertSame('Belum Selesai: 1 • Selesai: 0 • Batal: 0', $completed['items'][0]['work_status_label']);
    }

    public function test_history_reads_projection_and_get_does_not_mutate_business_tables(): void
    {
        $this->seedNoteOnly('without-projection', 25000, Note::STATE_OPEN);
        $this->seedProjectedNote('with-projection', 25000, 0, Note::STATE_OPEN, WorkItem::STATUS_DONE);
        $before = $this->businessCounts();

        $result = app(CashierNoteHistoryTableQuery::class)->get([]);

        self::assertSame(['with-projection'], array_column($result['items'], 'note_id'));
        self::assertSame($before, $this->businessCounts());
    }

    public function test_endpoint_rejects_unknown_bucket_instead_of_silently_reclassifying(): void
    {
        $this->loginAsKasir();

        $this->getJson(route('cashier.notes.table', ['bucket' => 'refund']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bucket']);
    }

    public function test_payment_filters_and_newest_first_respect_role_history_and_cashier_collection_window(): void
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $old = now()->subDays(3)->toDateString();
        $this->seedProjectedNote('old-paid', 12000, 12000, Note::STATE_CLOSED, WorkItem::STATUS_DONE,
            createdAt: $old.' 08:00:00', transactionDate: $old, closedAt: $old.' 09:00:00');
        $this->seedProjectedNote('old-dp', 12000, 5000, Note::STATE_OPEN, WorkItem::STATUS_OPEN,
            createdAt: $old.' 10:00:00', transactionDate: $old);
        $this->seedProjectedNote('yesterday-paid', 12000, 12000, Note::STATE_CLOSED, WorkItem::STATUS_OPEN,
            createdAt: $yesterday.' 11:00:00', transactionDate: $yesterday, closedAt: $yesterday.' 12:00:00');
        $this->seedProjectedNote('cancelled', 12000, 0, Note::STATE_CANCELLED, WorkItem::STATUS_CANCELED,
            createdAt: $today.' 08:00:00');
        $this->seedProjectedNote('today-paid', 12000, 12000, Note::STATE_CLOSED, WorkItem::STATUS_DONE,
            createdAt: $today.' 09:00:00', closedAt: $today.' 10:00:00');

        $ids = fn (string $role, array $filters = []) => array_column(
            $this->getJson(route($role.'.notes.table', $filters))->assertOk()->json('data.items'), 'note_id',
        );
        $this->loginAsKasir();
        self::assertSame(['today-paid', 'cancelled', 'yesterday-paid', 'old-dp'], $ids('cashier'));
        self::assertSame(['today-paid', 'yesterday-paid'], $ids('cashier', ['bucket' => 'completed']));
        self::assertSame(['old-dp'], $ids('cashier', ['bucket' => 'unfinished']));
        $this->get(route('admin.notes.workspace.create'))->assertRedirect(route('cashier.dashboard'));

        $admin = $this->loginAsAuthorizedAdmin();
        self::assertSame(['today-paid', 'cancelled', 'yesterday-paid', 'old-dp', 'old-paid'], $ids('admin'));
        self::assertSame(['today-paid', 'yesterday-paid', 'old-paid'], $ids('admin', ['bucket' => 'completed']));
        self::assertSame(['old-dp'], $ids('admin', ['bucket' => 'unfinished']));
        self::assertSame(['yesterday-paid'], $ids('admin', [
            'bucket' => 'completed', 'date_from' => $yesterday, 'date_to' => $yesterday,
        ]));
        $this->getJson(route('admin.notes.table', ['bucket' => 'invalid']))->assertUnprocessable();
        $this->get(route('admin.notes.index'))->assertOk()->assertSee('Tambah Nota');
        app(AdminTransactionCapabilityStatePort::class)->deactivate((string) $admin->getAuthIdentifier());
        $this->get(route('admin.notes.index'))->assertOk()->assertDontSee('Tambah Nota');
        $this->get(route('admin.notes.workspace.create'))->assertForbidden();
        $this->post(route('admin.notes.workspace.store'))->assertForbidden();
    }

    private function seedProjectedNote(
        string $id,
        int $total,
        int $netPaid,
        string $noteState,
        string $workStatus,
        string $customer = 'Customer Queue',
        ?string $createdAt = null,
        ?string $transactionDate = null,
        ?string $closedAt = null,
    ): void {
        $transactionDate ??= date('Y-m-d');
        $this->seedNoteOnly($id, $total, $noteState, $customer, $createdAt, $transactionDate, $closedAt);
        DB::table('work_items')->insert([
            'id' => $id.'-work',
            'note_id' => $id,
            'line_no' => 1,
            'transaction_type' => WorkItem::TYPE_SERVICE_ONLY,
            'status' => $workStatus,
            'subtotal_rupiah' => $total,
        ]);
        DB::table('note_history_projection')->insert([
            'note_id' => $id,
            'transaction_date' => $transactionDate,
            'note_state' => $noteState,
            'customer_name' => $customer,
            'customer_name_normalized' => mb_strtolower($customer),
            'customer_phone' => null,
            'total_rupiah' => $total,
            'allocated_rupiah' => $netPaid,
            'refunded_rupiah' => $noteState === Note::STATE_REFUNDED ? $total : 0,
            'net_paid_rupiah' => $netPaid,
            'outstanding_rupiah' => max($total - $netPaid, 0),
            'line_open_count' => $netPaid < $total ? 1 : 0,
            'line_close_count' => $netPaid >= $total ? 1 : 0,
            'line_refund_count' => $noteState === Note::STATE_REFUNDED ? 1 : 0,
            'has_open_lines' => $netPaid < $total,
            'has_close_lines' => $netPaid >= $total,
            'has_refund_lines' => $noteState === Note::STATE_REFUNDED,
            'projected_at' => now(),
        ]);
    }

    private function seedNoteOnly(
        string $id,
        int $total,
        string $noteState,
        string $customer = 'Customer Queue',
        ?string $createdAt = null,
        ?string $transactionDate = null,
        ?string $closedAt = null,
    ): void {
        DB::table('notes')->insert([
            'id' => $id,
            'customer_name' => $customer,
            'customer_phone' => null,
            'transaction_date' => $transactionDate ?? date('Y-m-d'),
            'note_state' => $noteState,
            'closed_at' => $closedAt,
            'total_rupiah' => $total,
            'created_at' => $createdAt ?? now(),
        ]);
    }

    /** @return array<string, int> */
    private function businessCounts(): array
    {
        return [
            'notes' => DB::table('notes')->count(),
            'work_items' => DB::table('work_items')->count(),
            'payments' => DB::table('customer_payments')->count(),
            'inventory_movements' => DB::table('inventory_movements')->count(),
            'audit_outbox' => DB::table('audit_outbox')->count(),
        ];
    }
}
