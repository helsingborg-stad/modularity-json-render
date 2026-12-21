@if ($hasContent)
    @if (empty($isJsonRenderPreview))
        @include('async-assets')
    @endif
    @element([
        'attributeList' => [
            'data-js-pagination-target' => true,
        ]
    ])
        @card([
        ])
            @includeWhen((!$hideTitle && !empty($postTitle)), 'partials.post-title')
            @if(!empty($explorer))
                @include('content.explorer')
            @else
                @includeFirst(['content.' . $view, 'content.visual'])
            @endif
        @endcard
        @if(!empty($show_pagination) && empty($isJsonRenderPreview) && empty($explorer))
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
@elseif ($canEditModules ?? false)
    @notice([
        'type' => 'info',
        'message' => [
            'title' => $lang->configurationTitle,
            'text' => $lang->configurationMessage,
        ],
        'icon' => ['name' => 'info'],
    ])
    @endnotice
@endif
