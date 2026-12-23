<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Core\Note\Revision\NoteRevision;

final class NoteRevisionTimelineParentResolver
{
    /**
     * @param array<string, NoteRevision> $all
     */
    public function resolve(NoteRevision $revision, array $all): ?NoteRevision
    {
        $parentId = $revision->parentRevisionId();

        if ($parentId !== null) {
            return $all[$parentId] ?? null;
        }

        // Older records may omit the parent. Never compare across a missing version.
        foreach ($all as $candidate) {
            if ($candidate->revisionNumber() === $revision->revisionNumber() - 1) {
                return $candidate;
            }
        }

        return null;
    }
}
