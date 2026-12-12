<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use Tests\TestCase;

final class ReportingReadModelContractFeatureTest extends TestCase
{
    public function test_reporting_blueprint_locks_reporting_as_read_model_boundary(): void
    {
        $path = base_path('docs/BLUEPRINT.md');

        $this->assertFileExists($path);

        $content = file_get_contents($path);

        $this->assertNotFalse($content);
        $this->assertStringContainsString(
            '**reporting diposisikan sebagai read model atas data domain final**',
            $content,
        );
        $this->assertStringContainsString(
            'reporting bukan sumber kebenaran utama domain',
            $content,
        );
    }

    public function test_reporting_blueprint_includes_expense_entries_as_domain_final_source(): void
    {
        $path = base_path('docs/BLUEPRINT.md');

        $this->assertFileExists($path);

        $content = file_get_contents($path);

        $this->assertNotFalse($content);
        $this->assertStringContainsString(
            'expense entries',
            $content,
        );
        $this->assertStringContainsString(
            'laporan biaya operasional',
            $content,
        );
    }

    public function test_blueprint_identifies_the_reporting_boundary(): void
    {
        $path = base_path('docs/BLUEPRINT.md');

        $this->assertFileExists($path);

        $content = file_get_contents($path);

        $this->assertNotFalse($content);
        $this->assertStringContainsString(
            '## Batas laporan',
            $content,
        );
    }
}
