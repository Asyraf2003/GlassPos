<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Application\Payment\Services\PaymentComponentSelectionIds;
use App\Core\Note\Note\Note;
use App\Core\Note\WorkItem\WorkItem;
use App\Core\Payment\PaymentComponentAllocation\PaymentComponentType;
use App\Core\Payment\Policies\DepositPolicy;
use App\Ports\Out\Payment\DepositPort;

final readonly class ServiceCancellation
{
    public function __construct(
        private DepositPort $deposits,
        private \App\Core\Payment\Policies\RefundPolicy $policy,
    ) {}

    /** @return array<string,array{retained:int,waived:int,refund:int}> */
    public function preview(Note $note, array $settlements): array
    {
        $deposit = $this->deposits->amount($note->id());
        $remaining = $this->policy->retainParts ? max(0, $deposit - array_sum($this->deposits->retained($note->id()))) : 0;
        if ($deposit <= 0) {
            return [];
        }
        $result = [];
        foreach ($note->workItems() as $item) {
            if ($item->status() === WorkItem::STATUS_CANCELED || $item->serviceDetail() === null
                || $item->externalPurchaseLines() !== []) {
                continue;
            }
            $paid = (int) ($settlements[$item->id()]['net_paid_rupiah'] ?? 0);
            if ($paid === 0 || (! $this->policy->retainParts && $paid >= $item->subtotalRupiah()->amount())) {
                continue;
            }
            $retained = min($paid, DepositPolicy::products($item), $remaining);
            $remaining -= $retained;
            $result[$item->id()] = [
                'retained' => $retained,
                'waived' => max(0, $item->subtotalRupiah()->amount() - $paid),
                'refund' => $paid - $retained,
            ];
        }

        return $result;
    }

    /** @return list<string> */
    public function targets(array $ids, array $preview): array
    {
        return array_map(static fn (string $id): string => ($preview[$id]['retained'] ?? 0) > 0
            ? PaymentComponentSelectionIds::fromParts($id, PaymentComponentType::SERVICE_FEE, $id)
            : $id, $ids);
    }

    public function record(Note $note, array $ids, array $settlements, string $date): void
    {
        $preview = $this->preview($note, $settlements);
        foreach ($note->workItems() as $item) {
            $id = $item->id();
            if (in_array($id, $ids, true) && $item->serviceDetail() !== null) {
                $this->deposits->cancel($note->id(), $id, $date,
                    $preview[$id]['retained'] ?? 0, $preview[$id]['waived'] ?? 0);
            }
        }
    }
}
