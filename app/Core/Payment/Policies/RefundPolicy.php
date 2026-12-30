<?php

declare(strict_types=1);

namespace App\Core\Payment\Policies;

final readonly class RefundPolicy
{
    public function __construct(public bool $returnToStock = false, public bool $retainParts = true) {}
}
