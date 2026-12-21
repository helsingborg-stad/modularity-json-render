@accordion([
        'heading' => $headings ?? [],
    ])
    @element([
        'attributeList' => [
            'data-js-pagination-container' => true,
            'data-js-mod-json-render-container' => empty($archive) ? $id : false
        ]
    ])
        <!-- Container for fetched data -->
        {!! $previewRows ?? '' !!}
    @endelement
@endaccordion