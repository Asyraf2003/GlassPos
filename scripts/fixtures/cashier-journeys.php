<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsPrimitiveLifecycleFixture;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

final class CashierJourneyFixture extends TestCase
{
    use BuildsPrimitiveLifecycleFixture;

    public function seedShop(): void
    {
        $this->setUp();
        self::assertSame('testing', app()->environment());
        self::assertMatchesRegularExpression('/^glasspos_browser[0-9]*$/', DB::connection()->getDatabaseName());
        self::assertSame(getenv('DB_SOCKET'), DB::selectOne('select @@socket as socket')->socket);
        self::assertSame(0, DB::table('users')->count());
        $this->preparePrimitiveFixture();
        $this->loginAsKasir()->forceFill(['email' => 'cashier@example.test'])->save();
        $this->loginAsKasir()->forceFill(['email' => 'second@example.test'])->save();
        $this->loginAsAuthorizedAdmin()->forceFill(['email' => 'admin@example.test'])->save();

        foreach (['Kampas' => 10000, 'Lampu' => 12000, 'Kabel' => 20000, 'Rantai' => 30000,
            'Ring' => 4000, 'Mur' => 6000, 'Baut' => 9000, 'Seal' => 12000, 'Karet' => 15000] as $name => $price) {
            $id = strtolower($name);
            $this->seedMinimalProduct($id, strtoupper($id), $name, 'QA', null, $price);
            DB::table('product_inventory')->insert(['product_id' => $id, 'qty_on_hand' => 20]);
            DB::table('product_inventory_costing')->insert(['product_id' => $id, 'avg_cost_rupiah' => 2000, 'inventory_value_rupiah' => 40000]);
            DB::table('inventory_movements')->insert([
                'id' => 'opening-'.$id, 'product_id' => $id, 'movement_type' => 'stock_in',
                'source_type' => 'seed_fixture', 'source_id' => 'opening-'.$id, 'tanggal_mutasi' => '2026-09-15',
                'qty_delta' => 20, 'unit_cost_rupiah' => 2000, 'total_cost_rupiah' => 40000,
            ]);
        }
        DB::table('service_catalog_items')->insert([
            'id' => 'qa-service', 'name' => 'Servis ringan', 'normalized_name' => 'servis ringan',
            'default_price_rupiah' => 7000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('service_product_templates')->where('id', 'primitive-template')->update(['default_service_price_rupiah' => 42726, 'default_package_total_rupiah' => 100000]);
        DB::table('service_catalog_items')->where('id', 'primitive-package-service')->update(['default_price_rupiah' => 42726]);
    }
}

(new CashierJourneyFixture('seedShop'))->seedShop();
