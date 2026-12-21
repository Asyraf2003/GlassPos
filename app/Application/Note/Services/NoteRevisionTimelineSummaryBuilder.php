<?php

declare(strict_types=1);

namespace App\Application\Note\Services;

use App\Core\Note\Revision\NoteRevision;

final class NoteRevisionTimelineSummaryBuilder
{
    public function __construct(
        private readonly NoteRevisionLineChangeFormatter $formatter,
    ) {
    }

    public function build(NoteRevision $revision, ?NoteRevision $parent): array
    {
        if ($parent === null) {
            return ['Ringkasan awal nota.'];
        }

        $current = $this->indexLines($revision);
        $previous = $this->indexLines($parent);
        $changes = [];
        if ($parent->transactionDate()->format('Y-m-d') !== $revision->transactionDate()->format('Y-m-d')) {
            $changes[] = 'Tanggal nota '.$parent->transactionDate()->format('d/m/Y').' → '.$revision->transactionDate()->format('d/m/Y');
        }
        if ($parent->customerName() !== $revision->customerName() || $parent->customerPhone() !== $revision->customerPhone()) {
            $changes[] = 'Data pelanggan diperbarui.';
        }

        foreach ($current as $lineNo => $line) {
            if (!isset($previous[$lineNo])) {
                $changes[] = $this->formatter->addedText($lineNo, $line);
                continue;
            }

            if ($this->formatter->signature($previous[$lineNo]) !== $this->formatter->signature($line)) {
                $changes[] = $this->formatter->changedText($lineNo, $previous[$lineNo], $line);
            }
        }

        foreach ($previous as $lineNo => $line) {
            if (!isset($current[$lineNo])) {
                $changes[] = $this->formatter->removedText($lineNo, $line);
            }
        }

        return $changes === [] ? ['Rincian dan nilai nota tetap.'] : $changes;
    }

    private function indexLines(NoteRevision $revision): array
    {
        $indexed = [];

        foreach ($revision->lines() as $line) {
            $indexed[$line->lineNo()] = $line;
        }

        ksort($indexed);

        return $indexed;
    }
}
