<?php

declare(strict_types=1);

namespace App\Core\Payment\Policies;

use App\Core\Note\Note\Note;
use App\Core\Note\WorkItem\WorkItem;
use App\Core\Shared\Exceptions\DomainException;

final readonly class DepositPolicy
{
    public function __construct(
        public bool $coverProducts = true,
        public int $floor = 1,
    ) {}

    public function minimum(Note $note): ?int
    {
        $products = 0;
        $hasService = false;
        foreach ($note->workItems() as $item) {
            if ($item->status() === WorkItem::STATUS_CANCELED) {
                continue;
            }
            $hasService = $hasService || $item->serviceDetail() !== null;
            $products += self::products($item);
        }

        return $hasService ? max($this->floor, $this->coverProducts ? $products : 0) : null;
    }

    public static function products(WorkItem $item): int
    {
        return $item->subtotalRupiah()->amount() - ($item->serviceDetail()?->totalPriceRupiah()->amount() ?? 0);
    }

    public function check(Note $note, int $amount): void
    {
        $minimum = $this->minimum($note);
        if ($minimum === null) {
            throw new DomainException('Nota barang saja bisa disimpan tanpa pembayaran atau langsung dilunasi.');
        }
        if ($amount < $minimum) {
            throw new DomainException('DP minimal Rp'.number_format($minimum, 0, ',', '.').'.');
        }
    }
}
