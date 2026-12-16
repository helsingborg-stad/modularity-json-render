@if (empty($url) || empty($view) || empty($headings))
    @if (current_user_can('edit_modules'))
        @notice([
            'type' => 'info',
            'message' => [
                'title' => __('Json Render', 'modularity-json-render'),
                'text' => __('Complete the data settings.', 'modularity-json-render'),
            ],
            'icon' => ['name' => 'info'],
        ])
        @endnotice
    @endif
    @php return; @endphp
@endif
@element([
    'attributeList' => [
        'data-js-pagination-target' => true,
    ]
])
    @card([
    ])
        @includeWhen((!$hideTitle && !empty($postTitle)), 'partials.post-title')
        @includeFirst(['content.' . $view, 'content.accordiontable'])
    @endcard
    @if(!empty($show_pagination))
        @pagination([
            'classList' => [
                'u-margin__y--3',
                'u-display--none',
                'u-justify-content--center'
            ],
            'current' => 1,
            'useJS' => true,
            'perPage' => !empty($per_page) ? $per_page : 10,
            'keepDOM' => true,
            'async' => true
        ])
        @endpagination
    @endif
@endelement
