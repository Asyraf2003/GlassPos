<?php

declare(strict_types=1);

namespace Tests\Feature\ReportingExports;

use App\Adapters\Out\Persistence\Eloquent\IdentityAccess\EloquentUser as User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

final class InventoryStockValueReportExcelExportFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_export_inventory_stock_value_report_as_xlsx_with_numeric_rupiah_cells(): void
    {
        $this->seedProduct('product-1', 'KB-001', 'Supra', 'Federal', 100, 15000);
        $this->seedProduct('product-2', 'KB-002', 'Vario', 'Federal', 90, 17000);
        $this->seedProduct('product-3', 'KB-003', 'Beat', 'Federal', 80, 16000);
        $this->seedProduct('product-4', 'KB-004', 'Scoopy', 'Federal', 85, 18000);
        $this->seedProduct('product-outside', 'KB-999', 'Outside', 'Federal', 88, 99000);

        DB::table('inventory_movements')->insert([
            [
                'id' => 'm1',
                'product_id' => 'product-1',
                'movement_type' => 'stock_in',
                'source_type' => 'supplier_receipt_line',
                'source_id' => 'sr1',
                'tanggal_mutasi' => '2030-01-07',
                'qty_delta' => 10,
                'unit_cost_rupiah' => 10000,
                'total_cost_rupiah' => 100000,
            ],
            [
                'id' => 'm2',
                'product_id' => 'product-1',
                'movement_type' => 'stock_out',
                'source_type' => 'work_item_store_stock_line',
                'source_id' => 'sto1',
                'tanggal_mutasi' => '2030-01-09',
                'qty_delta' => -4,
                'unit_cost_rupiah' => 10000,
                'total_cost_rupiah' => -40000,
            ],
            [
                'id' => 'm3',
                'product_id' => 'product-2',
                'movement_type' => 'stock_in',
                'source_type' => 'supplier_receipt_line',
                'source_id' => 'sr2',
                'tanggal_mutasi' => '2030-01-09',
                'qty_delta' => 3,
                'unit_cost_rupiah' => 12000,
                'total_cost_rupiah' => 36000,
            ],
            [
                'id' => 'm-outside',
                'product_id' => 'product-outside',
                'movement_type' => 'stock_in',
                'source_type' => 'supplier_receipt_line',
                'source_id' => 'sr-outside',
                'tanggal_mutasi' => '2030-02-01',
                'qty_delta' => 99,
                'unit_cost_rupiah' => 10000,
                'total_cost_rupiah' => 990000,
            ],
        ]);

        DB::table('product_inventory')->insert([
            ['product_id' => 'product-1', 'qty_on_hand' => 6],
            ['product_id' => 'product-2', 'qty_on_hand' => 3],
            ['product_id' => 'product-3', 'qty_on_hand' => 5],
            ['product_id' => 'product-4', 'qty_on_hand' => 7],
        ]);

        DB::table('product_inventory_costing')->insert([
            ['product_id' => 'product-1', 'avg_cost_rupiah' => 10000, 'inventory_value_rupiah' => 60000],
            ['product_id' => 'product-2', 'avg_cost_rupiah' => 12000, 'inventory_value_rupiah' => 36000],
            ['product_id' => 'product-3', 'avg_cost_rupiah' => 9000, 'inventory_value_rupiah' => 45000],
            ['product_id' => 'product-4', 'avg_cost_rupiah' => 10000, 'inventory_value_rupiah' => 70000],
        ]);

        $response = $this->actingAs($this->user('admin'))->get(
            route('admin.reports.inventory_stock_value.export_excel', [
                'period_mode' => 'monthly',
                'reference_date' => '2030-01-31',
            ])
        );

        $response->assertOk();
        $response->assertDownload('laporan-stok-persediaan-2030-01-01-sampai-2030-01-31.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'inventory-stock-value-report-');
        file_put_contents($path, $response->streamedContent());

        $spreadsheet = IOFactory::load($path);

        $this->assertSame(['Ringkasan', 'Snapshot Stok', 'Mutasi Periode', 'Diagnostik Saat Ini', 'Metadata'], $spreadsheet->getSheetNames());

        $summary = $spreadsheet->getSheetByName('Ringkasan');
        $snapshot = $spreadsheet->getSheetByName('Snapshot Stok');
        $movement = $spreadsheet->getSheetByName('Mutasi Periode');

        $this->assertNotNull($summary);
        $this->assertNotNull($snapshot);
        $this->assertNotNull($movement);

        $this->assertSame('Stok dan Nilai Persediaan', $summary->getCell('A1')->getValue());
        $this->assertSame('Januari 2030', $summary->getCell('B2')->getValue());
        $this->assertSame(2, $summary->getCell('B6')->getValue());
        $this->assertSame(2, $summary->getCell('B7')->getValue());
        $this->assertSame(9, $summary->getCell('B8')->getValue());
        $this->assertSame(96000, $summary->getCell('B9')->getValue());
        $this->assertSame(13, $summary->getCell('B10')->getValue());
        $this->assertSame(4, $summary->getCell('B11')->getValue());
        $this->assertSame(96000, $summary->getCell('B17')->getValue());

        $this->assertSame('Nama Barang', $snapshot->getCell('C1')->getValue());
        $this->assertSame('Supra', $snapshot->getCell('C2')->getValue());
        $this->assertSame(6, $snapshot->getCell('F2')->getValue());
        $this->assertSame(10000, $snapshot->getCell('G2')->getValue());
        $this->assertSame(60000, $snapshot->getCell('H2')->getValue());
        $this->assertNull($snapshot->getCell('C4')->getValue());
        $this->assertNull($snapshot->getCell('C6')->getValue());

        $this->assertSame('Nama Barang', $movement->getCell('C1')->getValue());
        $this->assertSame('Supra', $movement->getCell('C2')->getValue());
        $this->assertSame(10, $movement->getCell('D2')->getValue());
        $this->assertSame(4, $movement->getCell('E2')->getValue());
        $this->assertSame(60000, $movement->getCell('M2')->getValue());
        $this->assertSame('Vario', $movement->getCell('C3')->getValue());
        $this->assertSame(36000, $movement->getCell('M3')->getValue());
        $this->assertNull($movement->getCell('C4')->getValue());

        unlink($path);
        $spreadsheet->disconnectWorksheets();
    }

    public function test_inventory_stock_value_excel_export_writes_formula_like_product_text_as_literal_strings(): void
    {
        $this->seedProduct('=1+1', '=2+2', '=3+3', '=4+4', 100, 15000);

        DB::table('inventory_movements')->insert([
            [
                'id' => 'formula-movement-1',
                'product_id' => '=1+1',
                'movement_type' => 'stock_in',
                'source_type' => 'supplier_receipt_line',
                'source_id' => 'formula-receipt-line-1',
                'tanggal_mutasi' => '2030-01-07',
                'qty_delta' => 10,
                'unit_cost_rupiah' => 10000,
                'total_cost_rupiah' => 100000,
            ],
        ]);

        DB::table('product_inventory')->insert([
            ['product_id' => '=1+1', 'qty_on_hand' => 10],
        ]);

        DB::table('product_inventory_costing')->insert([
            ['product_id' => '=1+1', 'avg_cost_rupiah' => 10000, 'inventory_value_rupiah' => 100000],
        ]);

        $response = $this->actingAs($this->user('admin'))->get(
            route('admin.reports.inventory_stock_value.export_excel', [
                'period_mode' => 'monthly',
                'reference_date' => '2030-01-31',
            ])
        );

        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'inventory-stock-value-formula-injection-');
        file_put_contents($path, $response->streamedContent());

        $spreadsheet = IOFactory::load($path);
        $snapshot = $spreadsheet->getSheetByName('Snapshot Stok');
        $movement = $spreadsheet->getSheetByName('Mutasi Periode');

        $this->assertNotNull($snapshot);
        $this->assertNotNull($movement);

        $this->assertSame("'=1+1", $snapshot->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $snapshot->getCell('A2')->getDataType());

        $this->assertSame("'=2+2", $snapshot->getCell('B2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $snapshot->getCell('B2')->getDataType());

        $this->assertSame("'=3+3", $snapshot->getCell('C2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $snapshot->getCell('C2')->getDataType());

        $this->assertSame("'=4+4", $snapshot->getCell('D2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $snapshot->getCell('D2')->getDataType());

        $this->assertSame("'=1+1", $movement->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $movement->getCell('A2')->getDataType());

        $this->assertSame("'=2+2", $movement->getCell('B2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $movement->getCell('B2')->getDataType());

        $this->assertSame("'=3+3", $movement->getCell('C2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $movement->getCell('C2')->getDataType());

        unlink($path);
        $spreadsheet->disconnectWorksheets();
    }

    public function test_inventory_stock_value_excel_export_shows_rounding_residual_diagnostics(): void
    {
        $this->seedProduct('product-residual', 'KB-RES', 'Residual Part', 'Federal', 30, 15000);

        DB::table('inventory_movements')->insert([
            [
                'id' => 'excel-residual-m1',
                'product_id' => 'product-residual',
                'movement_type' => 'stock_in',
                'source_type' => 'supplier_receipt_line',
                'source_id' => 'excel-residual-receipt-line-1',
                'tanggal_mutasi' => '2030-01-07',
                'qty_delta' => 30,
                'unit_cost_rupiah' => 1149,
                'total_cost_rupiah' => 34493,
            ],
        ]);

        DB::table('product_inventory')->insert([
            ['product_id' => 'product-residual', 'qty_on_hand' => 30],
        ]);

        DB::table('product_inventory_costing')->insert([
            ['product_id' => 'product-residual', 'avg_cost_rupiah' => 1149, 'inventory_value_rupiah' => 34493],
        ]);

        $response = $this->actingAs($this->user('admin'))->get(
            route('admin.reports.inventory_stock_value.export_excel', [
                'period_mode' => 'monthly',
                'reference_date' => '2030-01-31',
            ])
        );

        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'inventory-stock-value-residual-diagnostic-');
        file_put_contents($path, $response->streamedContent());

        $spreadsheet = IOFactory::load($path);
        $summary = $spreadsheet->getSheetByName('Ringkasan');
        $snapshot = $spreadsheet->getSheetByName('Snapshot Stok');

        $this->assertNotNull($summary);
        $this->assertNotNull($snapshot);

        $summaryCells = [];
        foreach ($summary->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $summaryCells[] = $cell->getValue();
            }
        }

        $snapshotCells = [];
        foreach ($snapshot->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $snapshotCells[] = $cell->getValue();
            }
        }

        $this->assertContains('Nilai Pembanding Avg x Qty', $summaryCells);
        $this->assertContains('Catatan Validasi Sistem', $summaryCells);
        $this->assertContains('Bagian ini mengecek apakah ringkasan stok saat ini cocok dengan riwayat keluar-masuk barang. Nilai sehat untuk selisih stok dan nilai adalah 0.', $summaryCells);
        $this->assertContains(34470, $summaryCells);
        $this->assertContains('Selisih Pembulatan Modal', $summaryCells);
        $this->assertContains(23, $summaryCells);
        $this->assertContains('Selisih Nilai vs Riwayat Saat Ini', $summaryCells);
        $this->assertContains(0, $summaryCells);

        $this->assertContains('Nilai Pembanding Avg x Qty', $snapshotCells);
        $this->assertContains('Selisih Pembulatan Modal', $snapshotCells);
        $this->assertContains('Selisih Nilai vs Riwayat', $snapshotCells);
        $this->assertContains(34470, $snapshotCells);
        $this->assertContains(23, $snapshotCells);

        unlink($path);
        $spreadsheet->disconnectWorksheets();
    }

    public function test_inventory_stock_value_excel_export_keeps_deleted_and_orphan_movement_labels_without_snapshot_pollution(): void
    {
        DB::table('products')->insert([
            [
                'id' => 'excel-product-active',
                'kode_barang' => 'KB-X-ACT',
                'nama_barang' => 'Excel Active Part',
                'merek' => 'Federal',
                'ukuran' => 100,
                'harga_jual' => 15000,
                'deleted_at' => null,
            ],
            [
                'id' => 'excel-product-deleted',
                'kode_barang' => 'KB-X-DEL',
                'nama_barang' => 'Excel Deleted Part',
                'merek' => 'Federal',
                'ukuran' => 100,
                'harga_jual' => 15000,
                'deleted_at' => '2030-01-15 10:00:00',
            ],
        ]);

        DB::table('inventory_movements')->insert([
            [
                'id' => 'excel-movement-active-in',
                'product_id' => 'excel-product-active',
                'movement_type' => 'stock_in',
                'source_type' => 'supplier_receipt_line',
                'source_id' => 'excel-receipt-active-line',
                'tanggal_mutasi' => '2030-01-10',
                'qty_delta' => 5,
                'unit_cost_rupiah' => 1000,
                'total_cost_rupiah' => 5000,
            ],
            [
                'id' => 'excel-movement-deleted-in',
                'product_id' => 'excel-product-deleted',
                'movement_type' => 'stock_in',
                'source_type' => 'supplier_receipt_line',
                'source_id' => 'excel-receipt-deleted-line',
                'tanggal_mutasi' => '2030-01-11',
                'qty_delta' => 2,
                'unit_cost_rupiah' => 2000,
                'total_cost_rupiah' => 4000,
            ],
        ]);

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            DB::table('inventory_movements')->insert([
                'id' => 'excel-movement-orphan-in',
                'product_id' => 'excel-product-orphan',
                'movement_type' => 'stock_in',
                'source_type' => 'supplier_receipt_line',
                'source_id' => 'excel-receipt-orphan-line',
                'tanggal_mutasi' => '2030-01-12',
                'qty_delta' => 3,
                'unit_cost_rupiah' => 3000,
                'total_cost_rupiah' => 9000,
            ]);
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        DB::table('product_inventory')->insert([
            ['product_id' => 'excel-product-active', 'qty_on_hand' => 5],
            ['product_id' => 'excel-product-deleted', 'qty_on_hand' => 2],
        ]);

        DB::table('product_inventory_costing')->insert([
            ['product_id' => 'excel-product-active', 'avg_cost_rupiah' => 1000, 'inventory_value_rupiah' => 5000],
            ['product_id' => 'excel-product-deleted', 'avg_cost_rupiah' => 2000, 'inventory_value_rupiah' => 4000],
        ]);

        $response = $this->actingAs($this->user('admin'))->get(
            route('admin.reports.inventory_stock_value.export_excel', [
                'period_mode' => 'monthly',
                'reference_date' => '2030-01-31',
            ])
        );

        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'inventory-stock-value-deleted-orphan-labels-');
        file_put_contents($path, $response->streamedContent());

        $spreadsheet = IOFactory::load($path);
        $snapshot = $spreadsheet->getSheetByName('Snapshot Stok');
        $movement = $spreadsheet->getSheetByName('Mutasi Periode');

        $this->assertNotNull($snapshot);
        $this->assertNotNull($movement);

        $snapshotProductIds = [];
        foreach (range(2, 20) as $rowNumber) {
            $value = $snapshot->getCell('A'.$rowNumber)->getValue();

            if ($value !== null) {
                $snapshotProductIds[] = $value;
            }
        }

        $this->assertSame(['excel-product-active'], $snapshotProductIds);

        $movementRowsByProductId = [];
        foreach (range(2, 20) as $rowNumber) {
            $productId = $movement->getCell('A'.$rowNumber)->getValue();

            if ($productId === null) {
                continue;
            }

            $movementRowsByProductId[$productId] = [
                'kode_barang' => $movement->getCell('B'.$rowNumber)->getValue(),
                'nama_barang' => $movement->getCell('C'.$rowNumber)->getValue(),
                'supply_in_qty' => $movement->getCell('D'.$rowNumber)->getValue(),
                'net_cost_delta_rupiah' => $movement->getCell('M'.$rowNumber)->getValue(),
            ];
        }

        $this->assertSame('Excel Active Part', $movementRowsByProductId['excel-product-active']['nama_barang']);
        $this->assertSame('KB-X-ACT', $movementRowsByProductId['excel-product-active']['kode_barang']);

        $this->assertSame('[Produk terhapus] Excel Deleted Part', $movementRowsByProductId['excel-product-deleted']['nama_barang']);
        $this->assertSame('KB-X-DEL', $movementRowsByProductId['excel-product-deleted']['kode_barang']);

        $this->assertSame('[Produk tidak ditemukan: excel-product-orphan]', $movementRowsByProductId['excel-product-orphan']['nama_barang']);
        $this->assertNull($movementRowsByProductId['excel-product-orphan']['kode_barang']);

        $this->assertSame(5, $movementRowsByProductId['excel-product-active']['supply_in_qty']);
        $this->assertSame(2, $movementRowsByProductId['excel-product-deleted']['supply_in_qty']);
        $this->assertSame(3, $movementRowsByProductId['excel-product-orphan']['supply_in_qty']);

        $this->assertSame(5000, $movementRowsByProductId['excel-product-active']['net_cost_delta_rupiah']);
        $this->assertSame(4000, $movementRowsByProductId['excel-product-deleted']['net_cost_delta_rupiah']);
        $this->assertSame(9000, $movementRowsByProductId['excel-product-orphan']['net_cost_delta_rupiah']);

        unlink($path);
        $spreadsheet->disconnectWorksheets();
    }

    public function test_kasir_cannot_export_inventory_stock_value_report(): void
    {
        $response = $this->actingAs($this->user('kasir'))->get(
            route('admin.reports.inventory_stock_value.export_excel')
        );

        $response->assertRedirect(route('cashier.dashboard'));
        $response->assertSessionHas('error', 'Halaman admin hanya untuk role admin.');
    }

    public function test_inventory_stock_value_excel_export_rejects_range_longer_than_366_days(): void
    {
        $response = $this->actingAs($this->user('admin'))->get(
            route('admin.reports.inventory_stock_value.export_excel', [
                'period_mode' => 'custom',
                'date_from' => '2030-01-01',
                'date_to' => '2031-01-02',
            ])
        );

        $response->assertStatus(422);
        $response->assertSeeText('Export Excel maksimal 366 hari.');
    }

    private function user(string $role): User
    {
        $user = User::query()->create([
            'name' => 'Test',
            'email' => $role.'-inventory-stock-value-report-export@example.test',
            'password' => 'password123',
        ]);

        DB::table('actor_accesses')->insert([
            'actor_id' => (string) $user->getAuthIdentifier(),
            'role' => $role,
        ]);

        return $user;
    }

    private function seedProduct(
        string $id,
        ?string $kodeBarang,
        string $namaBarang,
        string $merek,
        ?int $ukuran,
        int $hargaJual,
    ): void {
        DB::table('products')->insert([
            'id' => $id,
            'kode_barang' => $kodeBarang,
            'nama_barang' => $namaBarang,
            'merek' => $merek,
            'ukuran' => $ukuran,
            'harga_jual' => $hargaJual,
        ]);
    }
}
