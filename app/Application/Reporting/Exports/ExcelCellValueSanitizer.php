<?php

declare(strict_types=1);

namespace App\Application\Reporting\Exports;

final class ExcelCellValueSanitizer
{
    public static function sanitizeString(string $value): string
    {
        if ($value === '' || $value === '-') {
            return $value;
        }

        $first = $value[0];

        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
