{{-- Render representative fragments so Component Library registers their assets on the initial request. --}}
@php
    $visual = in_array($view, \ModularityJsonRender\Api\Config::VISUAL_VIEWS, true);
    $visualRecords = $visual && (empty($explorer) || ($explorer['allowRows'] ?? false) === true);
    $sample = [
        'columns' => [['label' => '', 'numeric' => false]],
        'rows' => [['Example']],
    ];
@endphp
<template data-mjr-async-assets>
    @if (!empty($explorer))
        @include('explorer-controls', [
            'uid' => uniqid('json-render-assets-'),
            'filters' => empty($explorer['filters']) ? [] : [['label' => '', 'options' => []]],
            'minimum' => 1,
            'floor' => 1,
            'views' => ['Example'],
        ])
        @include('explorer-results', $sample)
    @endif

    @if ($visualRecords)
        @php
            $appearance = json_decode($fieldMap, true)['appearance'] ?? [];
            $record = [
                'heading' => [['value' => 'Example']],
                'appearance' => [
                    'image' => empty($appearance['image']) ? '' : includes_url('images/blank.gif'),
                    'link' => empty($appearance['link']) ? '' : home_url('/'),
                ],
            ];
        @endphp
        @if (empty($explorer))
            @include('visual-items', ['items' => [$record]])
        @else
            @include('explorer-results', [
                ...$sample,
                'recordsHtml' => ' ',
                'recordLayout' => $view,
                'recordColumns' => $columns,
            ])
            @include('visual-items', ['items' => [$record]])
        @endif
    @elseif (empty($explorer))
        @php
            $items = [[
                'heading' => ['Example'],
                'content' => [['label' => 'Example', 'value' => 'Example', 'prefix' => '', 'suffix' => '']],
            ]];
        @endphp
        @include('json-renderer-item-view', ['items' => $items])
    @endif
</template>
