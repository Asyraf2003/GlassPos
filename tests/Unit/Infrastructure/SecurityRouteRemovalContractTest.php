<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure;

use App\Adapters\In\Http\Requests\ProductCatalog\UpdateProductRequest;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class SecurityRouteRemovalContractTest extends TestCase
{
    public function test_legacy_unprotected_mutation_routes_are_removed(): void
    {
        $routes = Route::getRoutes();

        foreach ([
            'product-catalog.products.create',
            'product-catalog.products.update',
            'procurement.supplier-invoices.create',
            'procurement.supplier-invoices.receive',
            'notes.create',
        ] as $removedName) {
            self::assertNull(
                $routes->getByName($removedName),
                "Legacy route {$removedName} must be removed.",
            );
        }
    }

    public function test_update_product_request_always_requires_change_reason(): void
    {
        $request = UpdateProductRequest::create('/admin/products/product-1', 'PUT');
        $rules = $request->rules();

        self::assertContains('required', $rules['change_reason']);
    }
}
