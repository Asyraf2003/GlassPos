<?php

declare(strict_types=1);

namespace App\Ports\Out\ProductCatalog;

interface ProductMaintenancePort
{
    public function actorRole(string $actorId): ?string;

    /** @return array<string,object> */
    public function products(array $ids): array;

    /** @param callable(array<string,object>):void $apply */
    public function withLockedProducts(array $ids, callable $apply): void;
}
