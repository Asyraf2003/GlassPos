<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Controllers\Admin\Product;

use App\Adapters\In\Http\Requests\ProductCatalog\CreateProductRequest;
use App\Adapters\In\Http\Support\SafeReturnToUrl;
use App\Application\ProductCatalog\Context\ProductChangeContext;
use App\Application\ProductCatalog\UseCases\CreateProductHandler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

final class StoreProductController extends Controller
{
    public function __invoke(
        CreateProductRequest $request,
        CreateProductHandler $useCase,
        ProductChangeContext $changeContext,
    ): RedirectResponse {
        $data = $request->validated();

        $user = $request->user();
        $actorId = $user?->getAuthIdentifier();

        $changeContext->set(
            $actorId !== null ? (string) $actorId : null,
            null,
            'web_admin',
            null,
        );

        $result = $useCase->handle(
            isset($data['kode_barang']) ? (string) $data['kode_barang'] : null,
            (string) $data['nama_barang'],
            (string) $data['merek'],
            isset($data['ukuran']) ? (int) $data['ukuran'] : null,
            (int) $data['harga_jual'],
            isset($data['reorder_point_qty']) ? (int) $data['reorder_point_qty'] : null,
            isset($data['critical_threshold_qty']) ? (int) $data['critical_threshold_qty'] : null,
        );

        if ($result->isFailure()) {
            if (($result->errors()['product'] ?? []) === ['PRODUCT_CODE_ALREADY_EXISTS']) {
                return back()
                    ->withErrors([
                        'kode_barang' => $result->message() ?? 'Kode barang sudah dipakai product lain.',
                    ])
                    ->withInput();
            }

            return back()
                ->withErrors([
                    'product' => $result->message() ?? 'Product master gagal dibuat.',
                ])
                ->withInput();
        }

        $returnTo = $this->resolveReturnTo($request->input('return_to'));
        $successMessage = $result->message() ?? 'Product master berhasil dibuat.';

        if ($returnTo !== null) {
            return redirect()
                ->to($returnTo)
                ->with('success', $successMessage . ' Silakan lanjutkan nota Anda.');
        }

        return redirect()
            ->route('admin.products.index')
            ->with('success', $successMessage);
    }

    private function resolveReturnTo(mixed $value): ?string
    {
        return SafeReturnToUrl::resolve(
            $value,
            route('admin.procurement.supplier-invoices.create'),
            route('admin.procurement.supplier-invoices.create', [], false),
        );
    }
}
