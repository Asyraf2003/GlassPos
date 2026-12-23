<?php

declare(strict_types=1);

namespace App\Adapters\Out\Audit;

use Illuminate\Support\Facades\DB;

final class AuditNoteTargets
{
    /** Resolve only the displayed page. Never use a URL from the audit payload. */
    public function attach(array $entries): array
    {
        $targets = [];
        $legacyCreates = [];
        foreach ($entries as $index => $entry) {
            $data = $entry['source'] === 'audit_events' ? $entry['context']['metadata'] : $entry['context'];
            $note = $entry['entity_type'] === 'note' ? $entry['entity_id'] : ($data['note_root_id'] ?? $data['note_id'] ?? null);
            $revision = $entry['entity_type'] === 'note_revision' ? $entry['entity_id']
                : ($data['restored_revision_id'] ?? $data['revision_id'] ?? $data['note_revision_id'] ?? $data['base_revision_id'] ?? null);
            if ((is_string($note) && $note !== '') || ($note === null && is_string($revision))) {
                if ($revision === null && $entry['event'] === 'transaction_workspace_created') {
                    $legacyCreates[$index] = $note;
                }
                $targets[$index] = ['note' => $note, 'revision' => is_string($revision) ? $revision : null];
            }
        }
        if ($targets === []) {
            return $entries;
        }

        $ids = array_filter(array_column($targets, 'revision'));
        $revisions = $ids === [] ? collect() : DB::table('note_revisions')
            ->whereIn('id', $ids)->get(['id', 'note_root_id', 'revision_number'])->keyBy('id');

        // An initial snapshot from an older imported note may have been made later
        // by an editor. Only use snapshots captured during workspace creation.
        if ($legacyCreates !== []) {
            $initial = DB::table('note_revisions')
                ->whereIn('note_root_id', $legacyCreates)
                ->where('revision_number', 1)
                ->where('reason', 'Bootstrap initial revision from transaction workspace create')
                ->get(['id', 'note_root_id', 'revision_number', 'created_by_actor_id'])
                ->keyBy('note_root_id');
            foreach ($legacyCreates as $index => $note) {
                if ($first = $initial->get($note)) {
                    $revisions->put($first->id, $first);
                    $targets[$index]['revision'] = $first->id;
                    $entries[$index]['actor_id'] ??= $first->created_by_actor_id;
                }
            }
        }

        $noteIds = array_merge(array_column($targets, 'note'), $revisions->pluck('note_root_id')->all());
        $notes = DB::table('notes')->whereIn('id', array_filter($noteIds))->pluck('id')->flip();
        foreach ($targets as $index => $target) {
            $revision = $revisions->get($target['revision']);
            $id = $target['note'] ?? $revision?->note_root_id;
            if ($id === null || ! $notes->has($id)) {
                continue;
            }
            $version = $revision?->note_root_id === $id ? (int) $revision->revision_number : null;
            $entries[$index]['note_url'] = route('admin.notes.show', ['noteId' => $id, 'version' => $version])
                .($version ? '#nota-v'.$version : '');
            $entries[$index]['note_label'] = $version ? 'Nota v'.$version : 'Buka nota';
        }

        return $entries;
    }
}
