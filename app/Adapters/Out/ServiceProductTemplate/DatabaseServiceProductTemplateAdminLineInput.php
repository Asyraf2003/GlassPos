<?php

declare(strict_types=1);

namespace App\Adapters\Out\ServiceProductTemplate;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DatabaseServiceProductTemplateAdminLineInput
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, int>  $existingQuantities
     * @return list<array{product_id:string,qty:int,sort_order:int}>
     */
    public function fromData(array $data, array $existingQuantities = []): array
    {
        $inputLines = is_array($data['product_lines'] ?? null) ? $data['product_lines'] : [];
        $lines = [[
            'product_id' => trim((string) $data['product_id']),
            'qty' => 1,
            'sort_order' => 0,
        ]];

        foreach ([1, 2] as $index) {
            $line = is_array($inputLines[$index] ?? null) ? $inputLines[$index] : [];
            $productId = trim((string) ($line['product_id'] ?? ''));

            if ($productId !== '') {
                $lines[] = [
                    'product_id' => $productId,
                    'qty' => 1,
                    'sort_order' => $index,
                ];
            }
        }

        $this->assertDistinct($lines);

        foreach ($lines as $index => $line) {
            $lines[$index]['qty'] = (int) ($data['quantities'][$index] ?? $existingQuantities[$line['product_id']] ?? 1);
        }

        return $lines;
    }

    /** @param list<array{product_id:string,qty:int,sort_order:int}> $lines */
    public function total(array $lines): int
    {
        $total = array_reduce(
            $lines,
            fn (int $sum, array $line): int => $sum + ($this->productPrice($line['product_id']) * $line['qty']),
            0,
        );
        if ($total > 2147483647) {
            throw ValidationException::withMessages(['quantities' => 'Total produk paket terlalu besar. Periksa jumlah produk.']);
        }

        return $total;
    }

    private function productPrice(string $productId): int
    {
        return (int) DB::table('products')
            ->where('id', trim($productId))
            ->whereNull('deleted_at')
            ->value('harga_jual');
    }

    /** @param list<array{product_id:string,qty:int,sort_order:int}> $lines */
    private function assertDistinct(array $lines): void
    {
        $ids = array_map(static fn (array $line): string => $line['product_id'], $lines);

        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['product_lines' => 'Produk paket tidak boleh duplikat.']);
        }
    }
}
