<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Application\ServiceProductTemplate\DTO\ServiceProductTemplatePackageLookupRow;
use App\Core\Shared\Exceptions\DomainException;
use App\Ports\Out\ServiceProductTemplate\ServiceProductTemplateLookupReaderPort;

final class CreateTransactionWorkspaceServiceStoreStockPackageTemplatePayloadGuard
{
    public function __construct(private readonly ServiceProductTemplateLookupReaderPort $templates)
    {
    }

    /**
     * @param array<string, mixed> $item
     * @param list<array<string, mixed>> $productLines
     */
    public function assert(array $item, array $productLines): void
    {
        $template = $this->activePackageForPrimaryProduct($productLines);
        $service = is_array($item['service'] ?? null) ? $item['service'] : [];
        $serviceName = trim((string) ($service['name'] ?? ''));

        if ($serviceName === '' || $this->normalized($serviceName) !== $this->normalized($template->serviceName)) {
            throw new DomainException('Payload paket servis + produk tidak sesuai template aktif.');
        }

        if (count($productLines) !== count($template->productLines)) {
            throw new DomainException('Payload paket servis + produk tidak sesuai template aktif.');
        }

        $submitted = (new CreateTransactionWorkspaceProductLineCollection())->lines($item['product_lines'] ?? []);
        foreach ($template->productLines as $index => $templateLine) {
            $line = $productLines[$index] ?? [];
            $productId = trim((string) ($line['product_id'] ?? ''));
            $qty = $line['qty'] ?? null;

            if ($productId !== $templateLine->productId || $qty !== $templateLine->qty) {
                throw new DomainException('Payload paket servis + produk tidak sesuai template aktif.');
            }
            if (($submitted[$index]['unit_price_rupiah'] ?? null) !== $templateLine->defaultUnitPriceRupiah) {
                throw new DomainException('Harga produk dalam paket berubah. Pilih ulang paket dan periksa total.');
            }
        }

        // Legacy forms send a negotiated package total instead of a service price.
        if (($service['price_rupiah'] ?? 0) > 0 && $service['price_rupiah'] !== $template->defaultServicePriceRupiah) {
            throw new DomainException('Harga paket berubah. Pilih ulang paket dan periksa total sebelum membayar.');
        }
    }

    /** @param list<array<string, mixed>> $productLines */
    private function activePackageForPrimaryProduct(array $productLines): ServiceProductTemplatePackageLookupRow
    {
        $line = $productLines[0] ?? [];
        $productId = trim((string) ($line['product_id'] ?? ''));

        if ($productId === '') {
            throw new DomainException('Paket servis + produk wajib memakai template aktif.');
        }

        $template = $this->templates->findActivePackageByProductId($productId);

        if ($template === null) {
            throw new DomainException('Paket servis + produk wajib memakai template aktif.');
        }

        return $template;
    }

    private function normalized(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim($value)) ?? trim($value));
    }
}
