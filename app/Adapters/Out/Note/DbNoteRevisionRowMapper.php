<?php

declare(strict_types=1);

namespace App\Adapters\Out\Note;

use App\Core\Note\Revision\NoteRevision;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class DbNoteRevisionRowMapper
{
    public function __construct(
        private readonly DbNoteRevisionLineRowMapper $lines,
    ) {
    }

    public function map(object $row): NoteRevision
    {
        return $this->mapMany([$row])[0];
    }

    /** @param list<object> $rows
     *  @return list<NoteRevision>
     */
    public function mapMany(array $rows): array
    {
        $lines = DB::table('note_revision_lines')
            ->whereIn('note_revision_id', array_column($rows, 'id'))
            ->orderBy('line_no')
            ->get()
            ->groupBy('note_revision_id');

        return array_map(fn (object $row) => $this->revision(
            $row,
            $lines->get($row->id, collect())->map(fn (object $line) => $this->lines->map($line))->all(),
        ), $rows);
    }

    private function revision(object $row, array $mappedLines): NoteRevision
    {
        return NoteRevision::create(
            (string) $row->id,
            (string) $row->note_root_id,
            (int) $row->revision_number,
            isset($row->parent_revision_id) ? (string) $row->parent_revision_id : null,
            isset($row->created_by_actor_id) ? (string) $row->created_by_actor_id : null,
            isset($row->reason) ? (string) $row->reason : null,
            (string) $row->customer_name,
            isset($row->customer_phone) ? (string) $row->customer_phone : null,
            new DateTimeImmutable((string) $row->transaction_date),
            (int) $row->grand_total_rupiah,
            $mappedLines,
            new DateTimeImmutable((string) $row->created_at),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toInsertRow(NoteRevision $revision): array
    {
        return [
            'id' => $revision->id(),
            'note_root_id' => $revision->noteRootId(),
            'revision_number' => $revision->revisionNumber(),
            'parent_revision_id' => $revision->parentRevisionId(),
            'created_by_actor_id' => $revision->createdByActorId(),
            'reason' => $revision->reason(),
            'customer_name' => $revision->customerName(),
            'customer_phone' => $revision->customerPhone(),
            'transaction_date' => $revision->transactionDate()->format('Y-m-d'),
            'grand_total_rupiah' => $revision->grandTotalRupiah(),
            'line_count' => $revision->lineCount(),
            'created_at' => $revision->createdAt()->format('Y-m-d H:i:s'),
            'updated_at' => null,
        ];
    }
}
