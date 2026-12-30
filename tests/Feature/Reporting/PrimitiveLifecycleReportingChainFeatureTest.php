<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Adapters\Out\Reporting\Queries\TransactionCashLedgerReportingQuery;
use App\Application\Reporting\UseCases\GetOperationalProfitSummaryHandler;
use App\Application\Reporting\UseCases\GetTransactionReportDatasetHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssertsPrimitiveReportingSurfaces;
use Tests\Support\BuildsPrimitiveLifecycleFixture;
use Tests\TestCase;

final class PrimitiveLifecycleReportingChainFeatureTest extends TestCase
{
    use AssertsPrimitiveReportingSurfaces;
    use BuildsPrimitiveLifecycleFixture;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_chain_e_reports_final_domain_without_mutation_and_keeps_event_date_distinct(): void
    {
        // Alternate workshop: accepted goods go back into stock.
        $returns = new \App\Core\Payment\Policies\RefundPolicy(returnToStock: true);
        $this->app->instance($returns::class, $returns);
        // Alternate workshop: a small first deposit is accepted.
        $policy = new \App\Core\Payment\Policies\DepositPolicy(coverProducts: false);
        $this->app->instance($policy::class, $policy);
        $this->preparePrimitiveFixture();
        $cashier = $this->loginAsKasir();
        $create = $this->primitiveWorkspace($this->primitiveItems(), 'report-e-create');
        $create['inline_payment'] = ['decision' => 'pay_partial', 'payment_method' => 'cash', 'paid_at' => '2026-09-15',
            'amount_paid_rupiah' => 73129, 'amount_received_rupiah' => 100003];
        $bad = $create;
        $bad['items'][0]['product_lines'][0]['qty'] = '-3';
        $this->post(route('notes.workspace.store'), $bad)->assertSessionHasErrors('qty');
        $bad = $create;
        $bad['inline_payment']['amount_received_rupiah'] = '-100003';
        $this->post(route('notes.workspace.store'), $bad)->assertSessionHasErrors('amount_received_rupiah');
        $bad = $create;
        $bad['items'][3]['external_purchase_lines'][0]['unit_cost_rupiah'] = '53.12';
        $this->post(route('notes.workspace.store'), $bad)->assertSessionHasErrors('unit_cost_rupiah');
        $this->assertDatabaseCount('notes', 0);
        $create['items'][0]['product_lines'][0]['unit_price_rupiah'] = 'Rp 47.513';
        $draft = route('cashier.notes.workspace.draft.save');
        $this->post($draft, ['workspace_mode' => 'create'] + $create)->assertOk();
        $this->post(route('notes.workspace.store'), $create)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('transaction_workspace_drafts', 0);
        $this->post($draft, ['workspace_mode' => 'create', 'note' => ['customer_name' => 'Next']])->assertOk();
        $this->post(route('notes.workspace.store'), $create)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('notes', 1);
        $this->assertDatabaseHas('transaction_workspace_drafts', ['workspace_key' => 'create']);
        $this->assertDatabaseHas('product_inventory', ['product_id' => 'primitive-p', 'qty_on_hand' => 14]);
        $this->assertDatabaseHas('work_item_store_stock_lines', ['product_id' => 'primitive-p', 'qty' => 3]);
        $id = (string) DB::table('notes')->value('id');
        $payment = route('cashier.notes.payments.store', ['noteId' => $id]);
        $this->checkpoint([395933, 73129, 0, 0, 73129, 322804, 82169, -62167]);
        $this->advancePrimitiveTime();
        $dp = $this->primitivePayment('report-e-dp2', 89457, 'transfer');
        foreach (['-89457', '894.57', '89abc457'] as $invalid) {
            $this->post($payment, ['amount_paid' => $invalid] + $dp)->assertSessionHasErrors('amount_paid');
        }
        $this->post($payment, ['idempotency_key' => null] + $dp)->assertSessionHasErrors('idempotency_key');
        $this->assertDatabaseCount('customer_payments', 1);
        $this->post($payment, $dp)->assertSessionHasErrors('payment');
        $this->post($payment, $dp)->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('customer_payments', 1);
        $this->checkpoint([395933, 73129, 0, 0, 73129, 322804, 82169, -62167]);
        $this->advancePrimitiveTime();
        $this->post($payment, $this->primitivePayment('report-e-full', 322804, 'transfer'))->assertSessionHasNoErrors();
        $this->checkpoint([395933, 395933, 0, 0, 395933, 0, 82169, 260637]);
        $oldProduct = (string) DB::table('work_items')->where('transaction_type', 'store_stock_sale_only')->value('id');
        $this->advancePrimitiveTime();
        $refund = ['selected_row_ids' => [$oldProduct], 'stock_returns' => [$oldProduct => true], 'refunded_at' => '2026-09-15', 'reason' => 'Chain E source refund', 'idempotency_key' => 'report-e-refund'];
        $this->post(route('cashier.notes.refunds.store', ['noteId' => $id]), $refund)->assertSessionHasNoErrors();
        $this->checkpoint([253394, 395933, 142539, 0, 253394, 0, 23006, 177261]);
        $this->assertDatabaseHas('work_items', ['id' => $oldProduct, 'status' => 'canceled']);
        $admin = $this->loginAsAuthorizedAdmin();
        $this->advancePrimitiveTime();
        $down = $this->primitiveWorkspace(array_slice($this->primitiveItems(51983), 1), 'report-e-down');
        $down['base_revision_id'] = $this->revisionBaseForTest($id);
        $editDraft = route('admin.notes.workspace.draft.save');
        $this->post($editDraft, ['workspace_mode' => 'edit', 'note_id' => $id] + $down)->assertOk();
        $invalidEdit = $down;
        $invalidEdit['items'][0]['service']['price_rupiah'] = '51xyz983';
        $this->patch(route('admin.notes.workspace.update', $id), $invalidEdit)->assertSessionHasErrors('price_rupiah');
        $this->assertDatabaseHas('transaction_workspace_drafts', ['workspace_key' => 'edit:'.$id]);
        self::assertSame($down['base_revision_id'], $this->revisionBaseForTest($id));
        $this->patch(route('admin.notes.workspace.update', ['noteId' => $id]), $down)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('transaction_workspace_drafts', ['workspace_key' => 'edit:'.$id]);
        $this->assertDatabaseHas('transaction_workspace_drafts', ['workspace_key' => 'create']);
        $this->assertDatabaseHas('product_inventory', ['product_id' => 'primitive-p', 'qty_on_hand' => 17]);
        $this->assertDatabaseHas('work_items', ['id' => $oldProduct, 'status' => 'canceled']);
        self::assertSame(3, DB::table('work_items')->where('note_id', $id)->where('status', '<>', 'canceled')->count());
        $this->post($editDraft, ['workspace_mode' => 'edit', 'note_id' => $id, 'base_revision_id' => $this->revisionBaseForTest($id)])->assertOk();
        $this->patch(route('admin.notes.workspace.update', $id), $down)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('transaction_workspace_drafts', ['workspace_key' => 'edit:'.$id]);
        $this->checkpoint([241658, 395933, 142539, 11736, 241658, 0, 23006, 165525]);
        self::assertSame('2026-09-15 09:04:00', DB::table('note_revision_surplus_dispositions')->value('occurred_at'));
        self::assertSame('2026-09-15 09:04:00', DB::table('note_revision_surplus_refund_payments')->value('occurred_at'));
        self::assertSame('2026-09-15', DB::table('note_revision_surplus_refund_payments')->value('effective_date'));
        $auditIds = [DB::table('note_revision_surplus_dispositions')->value('audit_event_id'),
            DB::table('note_revision_surplus_refund_payments')->value('audit_event_id')];
        self::assertSame(['2026-09-15 09:04:00', '2026-09-15 09:04:00'],
            DB::table('audit_events')->whereIn('id', $auditIds)->pluck('occurred_at')->all());
        $this->advancePrimitiveTime();
        $items = $this->primitiveItems(70211);
        $up = $this->primitiveWorkspace([$items[3], $items[2], $items[1], ['entry_mode' => 'product',
            'product_lines' => [['product_id' => 'primitive-r', 'qty' => 5, 'unit_price_rupiah' => 33571]]]], 'report-e-up');
        $up['base_revision_id'] = $this->revisionBaseForTest($id);
        $this->patch(route('admin.notes.workspace.update', ['noteId' => $id]), $up)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('work_items', ['id' => $oldProduct, 'status' => 'canceled']);
        self::assertSame(4, DB::table('work_items')->where('note_id', $id)->where('status', '<>', 'canceled')->count());
        foreach (['service_with_external_purchase' => 90418, 'service_with_store_stock_part' => 99257,
            'service_only' => 70211, 'store_stock_sale_only' => 167855] as $type => $subtotal) {
            $this->assertDatabaseHas('work_items', ['note_id' => $id, 'transaction_type' => $type, 'subtotal_rupiah' => $subtotal]);
        }
        $this->assertDatabaseHas('work_item_store_stock_lines', ['product_id' => 'primitive-r', 'qty' => 5]);
        $this->assertDatabaseHas('product_inventory', ['product_id' => 'primitive-r', 'qty_on_hand' => 14]);
        $this->assertDatabaseHas('product_inventory', ['product_id' => 'primitive-q', 'qty_on_hand' => 21]);
        $this->checkpoint([427741, 395933, 142539, 11736, 241658, 186083, 91551, 96980]);
        $this->actingAs($cashier);
        $this->advancePrimitiveTime();
        $this->post($payment, $this->primitivePayment('report-e-new-dp', 27119, 'transfer'))->assertSessionHasErrors('payment');
        $this->checkpoint([427741, 395933, 142539, 11736, 241658, 186083, 91551, 96980]);
        // Integrate the one prescribed period probe at B8; the combined event window still owns E8 totals.
        Carbon::setTestNow('2026-09-16 10:11:12');
        $final = $this->primitivePayment('report-e-final', 186083, 'cash', 200003);
        $final['paid_at'] = '2026-09-16';
        $this->post($payment, $final)->assertSessionHasNoErrors();
        $this->checkpoint([427741, 582016, 142539, 11736, 427741, 0, 91551, 283063]);
        $beforePeriodReads = $this->evidence();
        self::assertSame('2026-09-16 10:11:12', Carbon::parse(DB::table('customer_payments')->where('amount_rupiah', 186083)->value('recorded_at'))->format('Y-m-d H:i:s'));
        $ledger = app(TransactionCashLedgerReportingQuery::class);
        self::assertSame(['total_in_rupiah' => 582016, 'cash_in_rupiah' => 259212, 'transfer_in_rupiah' => 322804, 'total_out_rupiah' => 154275], $ledger->reconciliation('2026-09-15', '2026-09-16'));
        $events = collect($ledger->rows('2026-09-15', '2026-09-16'));
        self::assertCount(3, $events->where('direction', 'in'));
        self::assertCount(3, $events->where('direction', 'out'));
        self::assertSame(300006, $events->sum('cash_amount_received_rupiah'));
        self::assertSame(40794, $events->sum('cash_change_rupiah'));
        self::assertSame(395933, $ledger->reconciliation('2026-09-15', '2026-09-15')['total_in_rupiah']);
        self::assertSame(186083, $ledger->reconciliation('2026-09-16', '2026-09-16')['total_in_rupiah']);
        $current = app(GetTransactionReportDatasetHandler::class)->handleCurrent('2026-09-15', '2026-09-15')->data();
        self::assertSame(0, $current['summary']['outstanding_rupiah']);
        self::assertSame(427741, $current['summary']['gross_transaction_rupiah']);
        $historical = app(GetTransactionReportDatasetHandler::class)->handle('2026-09-15', '2026-09-15')->data();
        self::assertSame(186083, $historical['summary']['outstanding_rupiah']);
        self::assertSame(241658, $historical['summary']['net_cash_collected_rupiah']);
        $settled = app(GetTransactionReportDatasetHandler::class)->handle('2026-09-15', '2026-09-16')->data();
        self::assertSame(0, $settled['summary']['outstanding_rupiah']);
        self::assertSame(427741, $settled['summary']['net_cash_collected_rupiah']);
        self::assertSame([], app(GetTransactionReportDatasetHandler::class)->handle('2026-09-16', '2026-09-16')->data()['rows']);
        self::assertSame($beforePeriodReads, $this->evidence());
    }

    private function checkpoint(array $expected): void
    {
        $before = $this->evidence();
        $first = null;
        for ($read = 0; $read < 2; $read++) {
            $report = app(GetTransactionReportDatasetHandler::class)->handleCurrent('2026-09-15', '2026-09-15');
            $profit = app(GetOperationalProfitSummaryHandler::class)->handle('2026-09-15', '2026-09-16');
            self::assertTrue($report->isSuccess(), (string) $report->message());
            self::assertTrue($profit->isSuccess(), (string) $profit->message());
            $summary = $report->data()['summary'];
            $costs = $profit->data()['row'];
            self::assertSame($expected, [$summary['gross_transaction_rupiah'], $costs['cash_in_rupiah'], $summary['refunded_rupiah'],
                $summary['surplus_refund_paid_rupiah'], $summary['net_cash_collected_rupiah'], $summary['outstanding_rupiah'],
                $costs['store_stock_cogs_rupiah'], $costs['cash_operational_profit_rupiah']]);
            self::assertSame(53127, $costs['external_purchase_cost_rupiah']);
            self::assertSame(0, $summary['remaining_refund_due_rupiah']);
            $all = [$report->data(), $profit->data(), app(TransactionCashLedgerReportingQuery::class)->rows('2026-09-15', '2026-09-16')];
            if ($first !== null) {
                self::assertSame($first, $all);
            }
            $first = $all;
        }
        $this->assertPrimitiveRelatedReports($expected[5], $expected[6]);
        if (in_array($expected[0], [253394, 241658, 427741], true)) {
            $this->assertPrimitiveReportSurfaces(app(GetTransactionReportDatasetHandler::class)->handle('2026-09-15', '2026-09-15')->data());
        }
        self::assertSame($before, $this->evidence(), 'Reporting must be read-only across raw domain effects');
    }

    private function evidence(): array
    {
        $rows = [];
        foreach (['notes', 'work_items', 'note_revisions', 'note_revision_lines', 'customer_payments', 'payment_allocations',
            'payment_component_allocations', 'customer_refunds', 'refund_component_allocations', 'note_revision_surplus_dispositions',
            'note_revision_surplus_refund_payments', 'inventory_movements', 'note_mutation_events', 'audit_events', 'audit_outbox', 'audit_logs',
            'customer_payment_cash_details', 'note_revision_settlements', 'note_mutation_snapshots', 'audit_event_snapshots',
            'work_item_store_stock_lines', 'work_item_external_purchase_lines', 'work_item_service_details',
            'product_inventory', 'product_inventory_costing', 'note_history_projection', 'idempotency_records'] as $table) {
            $key = match ($table) {
                'work_item_service_details' => 'work_item_id',
                'product_inventory', 'product_inventory_costing' => 'product_id',
                'note_history_projection' => 'note_id',
                'customer_payment_cash_details' => 'customer_payment_id',
                default => 'id',
            };
            $rows[$table] = DB::table($table)->orderBy($key)->get()->toJson();
        }

        return $rows;
    }
}
