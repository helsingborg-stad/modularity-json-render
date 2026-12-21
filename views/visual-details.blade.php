@if($details !== [])
    <dl class="u-padding--2">
        @foreach($details as $detail)
            <dt class="u-font-weight--bold">{{ $detail['label'] ?: __('Details', 'modularity-json-render') }}</dt>
            <dd>{{ ($detail['prefix'] ?? '') . $detail['value'] . ($detail['suffix'] ?? '') }}</dd>
        @endforeach
    </dl>
@endif
