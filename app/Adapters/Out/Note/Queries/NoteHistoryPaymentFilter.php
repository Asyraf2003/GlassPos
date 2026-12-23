<?php

declare(strict_types=1);

namespace App\Adapters\Out\Note\Queries;

use App\Core\Note\Note\Note;
use Illuminate\Database\Query\Builder;

final class NoteHistoryPaymentFilter
{
    public static function apply(Builder $query, string $bucket): Builder
    {
        if ($bucket === 'all') {
            return $query;
        }

        // Refunds and cancellations stay in history without being classified as sales.
        return $query
            ->whereNotIn('note_history_projection.note_state', [Note::STATE_REFUNDED, Note::STATE_CANCELLED])
            ->where('note_history_projection.outstanding_rupiah', $bucket === 'completed' ? '=' : '>', 0);
    }
}
