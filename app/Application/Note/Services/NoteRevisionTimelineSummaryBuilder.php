<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Core\Note\Revision\NoteRevision;

final class NoteRevisionTimelineSummaryBuilder
{
    public function __construct(
        private readonly NoteRevisionLineSnapshotViewMapper $snapshots,
    ) {}

    public function build(NoteRevision $revision, ?NoteRevision $parent): array
    {
        $current = $this->snapshots->mapMany($revision->lines());
        $previous = $this->snapshots->mapMany($parent?->lines() ?? []);
        $fields = [];
        $summary = [];

        if ($parent !== null) {
            foreach ([
                'Pelanggan' => [$parent->customerName(), $revision->customerName()],
                'Telepon' => [$parent->customerPhone(), $revision->customerPhone()],
                'Tanggal nota' => [$parent->transactionDate()->format('d/m/Y'), $revision->transactionDate()->format('d/m/Y')],
            ] as $label => [$before, $after]) {
                if ($before !== $after) {
                    $fields[] = ['label' => $label, 'before' => $before, 'after' => $after];
                    $summary[] = $label.' '.($before ?? '—').' → '.($after ?? '—');
                }
            }

            // Rebuilding a cart can change row IDs and positions. Match each identical
            // snapshot once, so deleting one of two identical items removes just one.
            $available = [];
            foreach ($previous as $index => $row) {
                $available[$this->key($row)][] = $index;
            }
            foreach ($current as $index => $row) {
                $key = $this->key($row);
                if (! empty($available[$key])) {
                    unset($previous[array_pop($available[$key])]);
                } else {
                    $current[$index]['added'] = true;
                }
            }
            foreach ($previous as $row) {
                $summary[] = '− '.$row['description'];
            }
            foreach ($current as $row) {
                if (isset($row['added'])) {
                    $summary[] = '+ '.$row['description'];
                }
            }
        }

        return [
            'parent_number' => $parent?->revisionNumber(),
            'field_changes' => $fields,
            'removed_rows' => array_values($previous),
            'line_snapshot_rows' => $current,
            'change_summary_lines' => $summary ?: [$parent ? 'Rincian dan nilai nota tetap.' : 'Ringkasan nota.'],
        ];
    }

    private function key(array $row): string
    {
        unset($row['line_no']);

        return json_encode($row, JSON_THROW_ON_ERROR);
    }
}
