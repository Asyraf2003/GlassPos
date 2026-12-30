<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class Wave1AccessAndSsrfSecurityFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_kasir_cannot_access_admin_product_or_procurement_mutations(): void
    {
        $this->loginAsKasir();

        $this->post(route('admin.products.store'), [
            'nama_barang' => 'Oli Ilegal',
            'merek' => 'X',
            'harga_jual' => 10000,
        ])->assertRedirect(route('cashier.dashboard'));

        $this->put(route('admin.products.update', ['productId' => 'p-1']), [
            'nama_barang' => 'Oli Ilegal',
            'merek' => 'X',
            'harga_jual' => 1,
            'change_reason' => 'Tamper harga',
        ])->assertRedirect(route('cashier.dashboard'));

        $this->post(route('admin.procurement.supplier-invoices.store'), [])
            ->assertRedirect(route('cashier.dashboard'));

        $this->post(route('admin.procurement.supplier-invoices.receive', ['supplierInvoiceId' => 'inv-1']), [])
            ->assertRedirect(route('cashier.dashboard'));
    }

    public function test_kasir_cannot_backdate_or_postdate_note_creation_outside_window(): void
    {
        $this->loginAsKasir();

        foreach ([
            date('Y-m-d', strtotime('-2 days')),
            date('Y-m-d', strtotime('+1 day')),
        ] as $forbiddenDate) {
            $this->post(route('notes.workspace.store'), [
                'idempotency_key' => 'backdate-'.$forbiddenDate,
                'note' => [
                    'customer_name' => 'Pelanggan Backdate',
                    'customer_phone' => '08123',
                    'transaction_date' => $forbiddenDate,
                ],
                'items' => [[
                    'entry_mode' => 'service',
                    'part_source' => 'none',
                    'service' => ['name' => 'Servis', 'price_rupiah' => 50000, 'notes' => ''],
                ]],
                'inline_payment' => ['decision' => 'skip'],
            ])->assertSessionHasErrors('workspace');
        }

        $this->assertDatabaseCount('notes', 0);
    }

    public function test_login_rate_limiter_blocks_ip_password_spraying(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->post(route('login.attempt'), [
                'email' => "spray{$i}@example.test",
                'password' => 'wrong-password',
            ])->assertStatus(302);
        }

        $this->post(route('login.attempt'), [
            'email' => 'spray16@example.test',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }
}
