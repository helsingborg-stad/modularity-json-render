@if($details !== [])
    <dl class="mjr-layout__details">
        @foreach($details as $detail)
            <dt>{{ $detail['label'] ?: __('Details', 'modularity-json-render') }}</dt>
            <dd>{{ ($detail['prefix'] ?? '') . $detail['value'] . ($detail['suffix'] ?? '') }}</dd>
        @endforeach
    </dl>
@endif
