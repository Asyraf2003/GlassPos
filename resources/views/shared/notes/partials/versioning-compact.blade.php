<div class="note-detail-version-list">
  @foreach ([$currentRevision, ...$timelineRevisions] as $entry)
    @php
      $number = (int) ($entry['revision_number'] ?? 0);
      $active = $loop->first;
      $parent = $entry['parent_number'] ?? null;
      $reason = $entry['reason'] ?? null;
      $automatic = $number === 1 && in_array($reason, [
        'Bootstrap initial revision from transaction workspace create',
        'Bootstrap initial revision from current root note state',
      ], true);
    @endphp
    @continue(!$number || (!$active && $number === ($currentRevision['revision_number'] ?? null)))
    <details id="nota-v{{ $number }}" class="note-detail-version-row{{ $active ? ' note-detail-version-row--current' : '' }}"
             @if (request()->query('version') === (string) $number) open @endif>
      <summary class="note-detail-version-head">
        <span class="note-detail-desktop-title-group">
          <span class="note-detail-version-name">v{{ $number }}</span>
          @if ($active)
            @include('shared.notes.partials.status-badge', ['label' => 'Aktif', 'tone' => 'info'])
          @endif
        </span>
        <time class="note-detail-version-time">{{ \App\Support\ViewDateFormatter::display($entry['created_at'] ?? null, true) }}</time>
        <strong>Rp {{ number_format($entry['grand_total_rupiah'] ?? 0, 0, ',', '.') }}</strong>
        <i class="bi bi-chevron-down" aria-hidden="true"></i>
      </summary>

      <div class="note-detail-version-summary">
        @if ($parent)
          <strong>Perubahan dari v{{ $parent }}</strong>
        @elseif ($number === 1)
          <strong>Nota awal</strong>
        @else
          <strong>Versi pembanding tidak tersedia</strong>
        @endif
        <div>{{ $entry['customer_name'] ?? '' }}
          @if (!empty($entry['customer_phone'])) · {{ $entry['customer_phone'] }} @endif
          @if (!empty($entry['transaction_date'])) · {{ \App\Support\ViewDateFormatter::display($entry['transaction_date']) }} @endif
        </div>
        @if ($automatic)
          <div>Versi awal dibuat otomatis oleh sistem.</div>
        @elseif ($reason !== null && $reason !== '')
          <div><strong>Alasan:</strong> {{ $reason }}</div>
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
        @foreach (['removed' => $entry['removed_rows'] ?? [], 'current' => $entry['line_snapshot_rows'] ?? []] as $group => $rows)
          @foreach ($rows as $line)
            @php($change = $group === 'removed' ? 'removed' : (!empty($line['added']) ? 'added' : 'same'))
            <div class="note-detail-version-line" data-change="{{ $change }}">
              @include('shared.notes.partials.version-sign')
              <span>
                <strong>{{ $line['description'] ?? $line['label'] ?? 'Rincian' }}</strong>
                <small class="d-block">v{{ $change === 'removed' ? $parent : $number }} · Rincian {{ $line['line_no'] ?? '—' }} · {{ $line['type_label'] ?? '' }} · {{ $line['status_label'] ?? $line['status'] ?? '' }}</small>
              </span>
              <strong>Rp {{ number_format($line['subtotal_rupiah'] ?? 0, 0, ',', '.') }}</strong>
            </div>
          @endforeach
        @endforeach
      </div>
    </details>
  @endforeach
</div>
