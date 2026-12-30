<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Application\Inventory\Services\RefundedStoreStockComponentTargets;
use App\Application\Payment\Services\PaymentComponentSelectionIds;
use App\Core\Payment\Policies\RefundPolicy;
use App\Core\Payment\PaymentComponentAllocation\PaymentComponentAllocation;

final class SelectedRowsRefundStockChoices
{
    public function __construct(
        private readonly RefundedStoreStockComponentTargets $targets,
        private readonly RefundPolicy $policy,
    ) {}

    /** @param list<string> $selectedIds @param list<PaymentComponentAllocation> $allocations @return array<string, bool> */
    public function defaults(array $selectedIds, array $allocations): array
    {
        $required = [];
        foreach ($allocations as $allocation) {
            if (PaymentComponentSelectionIds::matches($allocation, $selectedIds)
                && $this->targets->supports($allocation->componentType())) {
                $required[$allocation->workItemId()] = $this->policy->returnToStock;
            }
        }
        return $required;
    }
}
