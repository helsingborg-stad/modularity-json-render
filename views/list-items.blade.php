@foreach($items as $item)
    @if(isset($item['heading'][0]) && $item['heading'][0] !== '')
        @collection__item([])
            @typography([
                'element' => 'h3',
                'variant' => 'h6'
            ])
                {!! $item['heading'][0] !!}
            @endtypography
        @endcollection__item
    @endif
@endforeach