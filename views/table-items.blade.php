@foreach($items as $index => $item)
    @table__row([
        'attributeList' => [
            'data-json-record-index' => $index, 'data-js-pagination-item' => true
        ]
    ])
        @foreach($item['heading'] as $heading)
            @table__cell([])
                {!! $heading !== null && $heading !== '' ? $heading : '—' !!}
            @endtable__cell
        @endforeach
    @endtable__row
@endforeach
