<?php

declare(strict_types=1);

namespace Database\Seeders\CreateOnly;

use Database\Seeders\CreateOnly\Support\CreateOnlyMasterSeeder;

final class CreateMasterDenseWeekSeeder extends CreateOnlyMasterSeeder
{
    public function run(): void
    {
        $this->assertLocalOrTesting();

        $this->seedSuppliers('week', 15);
        $this->seedProducts('week', 150);
        $this->seedServiceCatalogDefaults();
        $this->seedEmployees('week', 10);
        // Payroll uses employee slots 14–19. Keep the same IDs as the monthly run.
        $this->seedEmployees('year', 6);
        $this->seedExpenseCategories('week');
    }
}
