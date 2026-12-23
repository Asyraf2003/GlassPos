<tr>
    <td><span class="audit-id text-truncate" title="{{ $entry['id'] }}">{{ $entry['id'] }}</span></td>
    <td class="text-nowrap">
        {{ \App\Support\ViewDateFormatter::display($entry['created_at'] ?? null, true) }}
    </td>
    <td>
        <span class="badge bg-light-secondary text-secondary">
            {{ $entry['source'] }}
        </span>
    </td>
    <td>
        <span title="{{ $entry['event'] }}">
            {{ str_replace('_', ' ', $entry['event']) }}
        </span>
    </td>
    <td>
        <div>{{ $entry['actor_id'] ?? '-' }}</div>
        @if (!empty($entry['actor_role']))
            <div class="small text-muted text-break">{{ $entry['actor_role'] }}</div>
        @endif
    </td>
    <td>
        @include('admin.audit_logs.partials.note-link')
        @if (!empty($entry['entity_type']) || empty($entry['note_url']))
            <div>{{ $entry['entity_type'] ?? '-' }}</div>
        @endif
        @if (!empty($entry['entity_id']))
            <div class="audit-entity-id small text-muted text-truncate" title="{{ $entry['entity_id'] }}">{{ $entry['entity_id'] }}</div>
        @endif
        @if (!empty($entry['bounded_context']))
            <div class="small text-muted text-break">{{ $entry['bounded_context'] }}</div>
        @endif
    </td>
    <td>{{ $entry['reason'] }}</td>
    <td><a href="{{ route('admin.audit-logs.show', ['source' => $entry['source'], 'auditId' => $entry['id']]) }}" class="btn btn-sm btn-light-primary">Detail</a></td>
</tr>
