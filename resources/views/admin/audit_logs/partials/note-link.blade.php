@if (!empty($entry['note_url']))
    <a class="d-block text-nowrap text-decoration-underline" href="{{ $entry['note_url'] }}">{{ $entry['note_label'] }}</a>
@endif
