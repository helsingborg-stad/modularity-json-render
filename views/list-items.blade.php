@foreach($items as $index => $item)
    @if(isset($item['heading'][0]) && $item['heading'][0] !== '')
        @collection__item(['attributeList' => ['data-json-record-index' => $index]])
            @typography([
                'element' => 'h3',
                'variant' => 'h6'
            ])
                {!! $item['heading'][0] !!}
            @endtypography
        @endcollection__item
    @endif
@endforeach