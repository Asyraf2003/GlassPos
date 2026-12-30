<?php

declare(strict_types=1);

namespace Tests\Feature\IdentityAccess;

use App\Adapters\Out\Persistence\Eloquent\IdentityAccess\EloquentUser as User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TransactionEntryMiddlewareFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_is_rejected_for_protected_transaction_routes(): void
    {
        foreach ($this->protectedRoutes() as $route) {
            $response = $this->postJson($route['uri'], $route['payload']);

            $response->assertStatus(401);
        }
    }

    public function test_authenticated_admin_without_active_capability_is_rejected_for_protected_transaction_routes(): void
    {
        $user = User::query()->create([
            'name' => 'Admin Tanpa Capability',
            'email' => 'admin-no-capability@example.test',
            'password' => 'password',
        ]);

        DB::table('actor_accesses')->insert([
            'actor_id' => (string) $user->getAuthIdentifier(),
            'role' => 'admin',
        ]);

        foreach ($this->protectedRoutes() as $route) {
            $response = $this->actingAs($user)->postJson($route['uri'], $route['payload']);

            $response->assertStatus(403);
            $response->assertJson([
                'success' => false,
                'data' => null,
                'message' => 'Admin belum diizinkan input transaksi.',
                'errors' => [
                    'capability' => ['ADMIN_TRANSACTION_CAPABILITY_DISABLED'],
                ],
            ]);
        }
    }

    public function test_removed_legacy_unprotected_routes_return_not_found(): void
    {
        $this->loginAsKasir();

        foreach ([
            '/notes/create',
            '/product-catalog/products/create',
            '/product-catalog/products/test-product-id/update',
            '/procurement/supplier-invoices/create',
            '/procurement/supplier-invoices/test-supplier-invoice-id/receive',
        ] as $legacyUri) {
            $this->postJson($legacyUri, [])->assertNotFound();
        }
    }

    /**
     * @return list<array{uri:string,payload:array<string,mixed>}>
     */
    private function protectedRoutes(): array
    {
        return [
            [
                'uri' => '/notes/workspace/store',
                'payload' => [],
            ],
            [
                'uri' => '/admin/notes/workspace/store',
                'payload' => [],
            ],
            [
                'uri' => '/admin/procurement/supplier-invoices',
                'payload' => [],
            ],
        ];
    }
}
