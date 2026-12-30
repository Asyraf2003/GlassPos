<?php

declare(strict_types=1);

namespace Tests\Feature\ProductCatalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class UpdateProductFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_update_product_endpoint_updates_existing_product(): void
    {
        $this->loginAsAuthorizedAdmin();
        DB::table('products')->insert([
            'id' => 'product-1',
            'kode_barang' => 'KB-001',
            'nama_barang' => 'Supra',
            'merek' => 'Federal',
            'ukuran' => 100,
            'harga_jual' => 15000,
        ]);

        $response = $this->put(route('admin.products.update', ['productId' => 'product-1']), [
            'kode_barang' => 'KB-001-REV',
            'nama_barang' => 'Supra X',
            'merek' => 'Federal',
            'ukuran' => 110,
            'harga_jual' => 18000,
            'change_reason' => 'Revisi harga dan ukuran produk',
        ]);

        $response->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseHas('products', [
            'id' => 'product-1',
            'kode_barang' => 'KB-001-REV',
            'nama_barang' => 'Supra X',
            'merek' => 'Federal',
            'ukuran' => 110,
            'harga_jual' => 18000,
        ]);
    }

    public function test_update_product_endpoint_rejects_duplicate_variant(): void
    {
        $this->loginAsAuthorizedAdmin();
        DB::table('products')->insert([
            'id' => 'product-1',
            'kode_barang' => null,
            'nama_barang' => 'Supra',
            'merek' => 'Federal',
            'ukuran' => 100,
            'harga_jual' => 15000,
        ]);

        DB::table('products')->insert([
            'id' => 'product-2',
            'kode_barang' => null,
            'nama_barang' => 'Vario',
            'merek' => 'Federal',
            'ukuran' => 120,
            'harga_jual' => 16000,
        ]);

        $response = $this->put(route('admin.products.update', ['productId' => 'product-2']), [
            'kode_barang' => null,
            'nama_barang' => 'Supra',
            'merek' => 'Federal',
            'ukuran' => 100,
            'harga_jual' => 17000,
            'change_reason' => 'Coba ubah ke varian duplikat',
        ]);

        $response->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', [
            'id' => 'product-2',
            'nama_barang' => 'Vario',
            'merek' => 'Federal',
            'ukuran' => 120,
            'harga_jual' => 16000,
        ]);
    }

    public function test_update_product_endpoint_returns_failure_when_product_not_found(): void
    {
        $this->loginAsAuthorizedAdmin();
        $response = $this->put(route('admin.products.update', ['productId' => 'missing-product']), [
            'kode_barang' => 'KB-404',
            'nama_barang' => 'Revo',
            'merek' => 'Federal',
            'ukuran' => 90,
            'harga_jual' => 14000,
            'change_reason' => 'Uji produk tidak ditemukan',
        ]);

        $response->assertRedirect(route('admin.products.index'))->assertSessionHas('error');

        $this->assertDatabaseCount('products', 0);
    }
}
