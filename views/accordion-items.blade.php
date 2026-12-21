@foreach($items as $index => $item)
    @accordion__item([
        'heading' => array_slice($item['heading'] ?? [], 0, 1),
        'attributeList' => [
            'data-json-record-index' => $index, 'data-js-pagination-item' => true
        ]
    ])
        @foreach($item['content'] ?? [] as $content)
            @if (($content['value'] ?? null) !== null && $content['value'] !== '')
                @if (!empty($content['label']))
                    @typography([
                        'element' => 'h3',
                        'variant' => 'h4',
                    ])
                        {{ $content['label'] }}
                    @endtypography
                @endif
                {!! wp_kses_post((string) $content['prefix']) !!}{{ $content['value'] }}{!! wp_kses_post((string) $content['suffix']) !!}
            @endif
        @endforeach
    @endaccordion__item
@endforeach