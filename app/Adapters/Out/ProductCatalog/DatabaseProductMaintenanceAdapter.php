<?php

declare(strict_types=1);

namespace App\Adapters\Out\ProductCatalog;

use App\Ports\Out\ProductCatalog\ProductMaintenancePort;
use Illuminate\Support\Facades\DB;

final class DatabaseProductMaintenanceAdapter implements ProductMaintenancePort
{
    public function actorRole(string $actorId): ?string
    {
        return DB::table('actor_accesses')->where('actor_id', $actorId)->value('role');
    }

    public function products(array $ids): array
    {
        return DB::table('products')->whereIn('id', array_unique($ids))->get()->keyBy('id')->all();
    }

    public function withLockedProducts(array $ids, callable $apply): void
    {
        DB::transaction(static function () use ($ids, $apply): void {
            $products = DB::table('products')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $apply($products->keyBy('id')->all());
        });
    }
}
