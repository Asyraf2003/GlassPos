<span class="version-sign" aria-hidden="true">{{ match ($change) { 'added' => '+', 'removed' => '−', default => '' } }}</span>
@if ($change !== 'same')
  <span class="visually-hidden">{{ $change === 'added' ? 'Ditambahkan' : 'Dihapus' }}</span>
@endif
