<div class="note-detail-version-list">
  @foreach ([$currentRevision, ...$timelineRevisions] as $entry)
    @continue(empty($entry['revision_number']) || (!$loop->first && $entry['revision_number'] === ($currentRevision['revision_number'] ?? null)))
    <details id="nota-v{{ $entry['revision_number'] }}" class="note-detail-version-row{{ $loop->first ? ' note-detail-version-row--current' : '' }}"
             @if (request()->query('version') === (string) $entry['revision_number']) open @endif>
      <summary class="note-detail-version-head">
        <span class="note-detail-desktop-title-group">
          <span class="note-detail-version-name">v{{ $entry['revision_number'] }}</span>
          @if ($loop->first)
            @include('shared.notes.partials.status-badge', ['label' => 'Aktif', 'tone' => 'info'])
          @endif
        </span>
        <time class="note-detail-version-time">{{ \App\Support\ViewDateFormatter::display($entry['created_at'] ?? null, true) }}</time>
        <strong>Rp {{ number_format($entry['grand_total_rupiah'] ?? 0, 0, ',', '.') }}</strong>
        <i class="bi bi-chevron-down" aria-hidden="true"></i>
      </summary>

      <div class="note-detail-version-summary">
        @if ($entry['parent_number'])
          <strong>Perubahan dari v{{ $entry['parent_number'] }}</strong>
        @elseif ($entry['revision_number'] === 1)
          <strong>Nota awal</strong>
        @else
          <strong>Versi pembanding tidak tersedia</strong>
        @endif
        <div>{{ $entry['customer_name'] ?? '' }}
          @if (!empty($entry['customer_phone'])) · {{ $entry['customer_phone'] }} @endif
          @if (!empty($entry['transaction_date'])) · {{ \App\Support\ViewDateFormatter::display($entry['transaction_date']) }} @endif
        </div>
        @if ($entry['automatic'])
          <div>Versi awal dibuat otomatis oleh sistem.</div>
        @elseif ($entry['reason'] !== null && $entry['reason'] !== '')
          <div><strong>Alasan:</strong> {{ $entry['reason'] }}</div>
        @endif
      </div>
      <div class="note-detail-version-lines">
        @foreach ($entry['field_changes'] ?? [] as $field)
          @foreach (['before' => 'removed', 'after' => 'added'] as $key => $change)
            <div class="note-detail-version-line" data-change="{{ $change }}">
              @include('shared.notes.partials.version-sign')
              <span>{{ $field['label'] }} · {{ $field[$key] ?? 'Kosong' }}</span>
            </div>
          @endforeach
        @endforeach
        @foreach ($entry['changes'] ?? [] as ['change' => $change, 'line' => $line])
            <div class="note-detail-version-line" data-change="{{ $change }}">
              @include('shared.notes.partials.version-sign')
              <span>
                <strong>{{ $line['description'] ?? $line['label'] ?? 'Rincian' }}</strong>
                <small class="d-block">v{{ $change === 'removed' ? $entry['parent_number'] : $entry['revision_number'] }} · Rincian {{ $line['line_no'] ?? '—' }} · {{ $line['type_label'] ?? '' }} · {{ $line['status_label'] ?? $line['status'] ?? '' }}</small>
              </span>
              <strong>Rp {{ number_format($line['subtotal_rupiah'] ?? 0, 0, ',', '.') }}</strong>
            </div>
        @endforeach
      </div>
    </details>
  @endforeach
</div>
