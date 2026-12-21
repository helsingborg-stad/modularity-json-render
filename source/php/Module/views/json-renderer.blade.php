@if ($hasContent)
    @if (empty($isJsonRenderPreview) && empty($archive))
        @include('async-assets')
    @endif
    @element([
        'attributeList' => empty($archive) ? ['data-js-pagination-target' => true] : []
    ])
        @if(!empty($archive) || in_array($view, \ModularityJsonRender\Api\Config::VISUAL_VIEWS, true))
            @if(!$hideTitle && !empty($postTitle))
                @typography(['element' => 'h2', 'classList' => ['u-margin__bottom--4']])
                    {{ $postTitle }}
                @endtypography
            @endif
            @if(!empty($archive))
                @include('content.archive')
            @else
                @include('content.visual')
            @endif
        @else
            @card([])
                @includeWhen((!$hideTitle && !empty($postTitle)), 'partials.post-title')
                @include('content.' . $view)
            @endcard
        @endif
        @if(!empty($show_pagination) && empty($isJsonRenderPreview) && empty($archive))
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
