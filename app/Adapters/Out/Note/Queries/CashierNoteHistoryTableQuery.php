<?php

declare(strict_types=1);

namespace App\Adapters\Out\Note\Queries;

use App\Ports\Out\ClockPort;
use App\Ports\Out\Note\CashierNoteHistoryTableReaderPort;

final class CashierNoteHistoryTableQuery implements CashierNoteHistoryTableReaderPort
{
    public function __construct(
        private readonly ClockPort $clock,
        private readonly CashierNoteHistoryBaseQuery $baseQuery,
        private readonly CashierNoteHistoryRowMapper $rowMapper,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   filters: array<string, mixed>,
     *   items: list<array<string, mixed>>,
     *   pagination: array<string, int>,
     *   summary: array{label: string}
     * }
     */
    public function get(array $filters): array
    {
        $today = $this->clock->now();
        $criteria = CashierNoteHistoryCriteria::fromFilters($filters, $today);
        $paginator = $this->baseQuery->paginate($criteria);
        $items = $this->rowMapper->map($paginator->items(), $today);

        return [
            'filters' => [
                'date' => $criteria->anchorDateText,
                'search' => $criteria->search,
                'bucket' => $criteria->bucket,
            ],
            'items' => $items,
            'pagination' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'summary' => [
                'label' => sprintf(
                    '%s · %d nota%s',
                    match ($criteria->bucket) {
                        CashierNoteHistoryCriteria::BUCKET_RECENT => 'Hari Ini & Kemarin',
                        CashierNoteHistoryCriteria::BUCKET_COMPLETED => 'Selesai Hari Ini',
                        default => 'Belum Lunas',
                    },
                    $paginator->total(),
                    $criteria->bucket === CashierNoteHistoryCriteria::BUCKET_COMPLETED
                        ? ' · '.$criteria->anchorDateText
                        : '',
                ),
            ],
        ];
    }
}
