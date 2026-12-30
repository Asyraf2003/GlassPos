<?php

declare(strict_types=1);

namespace App\Core\Reporting;

final class PackageServiceShare
{
    /** @return array{int,int} */
    public static function afterRefund(int $mechanic, int $shop, int $refund): array
    {
        $gross = $mechanic + $shop;
        $net = max(0, $gross - $refund);
        $fee = $gross > 0 ? (int) round($mechanic * $net / $gross) : 0;

        return [$fee, $net - $fee];
    }
}
