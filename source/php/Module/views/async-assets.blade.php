{{-- Render representative fragments so Component Library registers their assets on the initial request. --}}
@php
    $visual = in_array($view, \ModularityJsonRender\Api\Config::VISUAL_VIEWS, true);
@endphp
<template data-mjr-async-assets>
    @if ($visual)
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
        @include('visual-items', ['items' => [$record]])
    @else
        @php
            $items = [[
                'heading' => ['Example'],
                'content' => [['label' => 'Example', 'value' => 'Example', 'prefix' => '', 'suffix' => '']],
            ]];
        @endphp
        @include('json-renderer-item-view', ['items' => $items])
    @endif
</template>
