<?php

declare(strict_types=1);

namespace Database\Seeders\CreateOnly;

use App\Application\ServiceProductTemplate\UseCases\CreateServiceProductTemplateHandler;
use Database\Seeders\CreateOnly\Support\CreateOnlyMasterSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CreateServicePackageSeeder extends CreateOnlyMasterSeeder
{
    public function run(CreateServiceProductTemplateHandler $packages): void
    {
        $this->assertLocalOrTesting();
        $admin = DB::table('users')->where('email', 'admin@gmail.com')->value('id');
        if ($admin === null || ! DB::table('actor_accesses')->where('actor_id', $admin)->where('role', 'admin')->exists()) {
            throw new RuntimeException('Akun admin demo diperlukan untuk paket servis.');
        }

        foreach (self::SERVICES as $index => [$name]) {
            $service = DB::table('service_catalog_items')->where('name', $name)->where('is_active', true)->value('id');
            if ($service === null) {
                throw new RuntimeException('Jasa contoh belum aktif: '.$name);
            }

            $product = sprintf('prod-week-%03d', $index * 2 + 1);
            if (DB::table('service_product_templates')->where('service_catalog_item_id', $service)
                ->where('product_id', $product)->where('is_active', true)->exists()) {
                continue;
            }

            $result = $packages->handle([
                ['product_id' => $product, 'qty' => 1, 'sort_order' => 0],
                ['product_id' => sprintf('prod-week-%03d', $index * 2 + 2), 'qty' => 1, 'sort_order' => 1],
            ], (string) $service, (string) $admin, 'seed');

            if ($result->isFailure()) {
                throw new RuntimeException('Paket '.$name.' gagal dibuat. '.$result->message());
            }
        }
    }
}
