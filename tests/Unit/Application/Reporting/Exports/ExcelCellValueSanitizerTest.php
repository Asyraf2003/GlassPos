<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Reporting\Exports;

use App\Application\Reporting\Exports\ExcelCellValueSanitizer;
use PHPUnit\Framework\TestCase;

final class ExcelCellValueSanitizerTest extends TestCase
{
    public function test_it_neutralizes_spreadsheet_formula_prefixes(): void
    {
        self::assertSame("'=CMD|' /C calc'!A0", ExcelCellValueSanitizer::sanitizeString("=CMD|' /C calc'!A0"));
        self::assertSame("'+1+1", ExcelCellValueSanitizer::sanitizeString('+1+1'));
        self::assertSame("'-1+1", ExcelCellValueSanitizer::sanitizeString('-1+1'));
        self::assertSame("'@SUM(A1:A2)", ExcelCellValueSanitizer::sanitizeString('@SUM(A1:A2)'));
        self::assertSame("'\t=1", ExcelCellValueSanitizer::sanitizeString("\t=1"));
        self::assertSame("'\r=1", ExcelCellValueSanitizer::sanitizeString("\r=1"));
    }

    public function test_it_preserves_safe_strings_and_empty_dash(): void
    {
        self::assertSame('', ExcelCellValueSanitizer::sanitizeString(''));
        self::assertSame('-', ExcelCellValueSanitizer::sanitizeString('-'));
        self::assertSame('Budi Santoso', ExcelCellValueSanitizer::sanitizeString('Budi Santoso'));
        self::assertSame('INV-2026-001', ExcelCellValueSanitizer::sanitizeString('INV-2026-001'));
    }
}
