@php
    $archive = \ModularityJsonRender\Api\PostsList::available();
    $columnClasses = \ModularityJsonRender\Api\PostsList::columns($columns ?? 3);
@endphp
@foreach($items as $index => $item)
    @php
        $primary = $item['heading'][0] ?? [];
        $heading = ($primary['prefix'] ?? '') . ($primary['value'] ?? '') . ($primary['suffix'] ?? '');
        $details = array_filter(array_merge(array_slice($item['heading'] ?? [], 1), $item['content'] ?? []), static fn ($field) => ($field['value'] ?? null) !== null && $field['value'] !== '');
        $appearance = $item['appearance'] ?? [];
        $imageUrl = esc_url_raw($appearance['image'] ?? '', ['https', 'http']);
        $link = esc_url_raw($appearance['link'] ?? '', ['https', 'http']);
        $source = array_key_exists('resolvedImage', $appearance) ? $appearance['resolvedImage'] : $imageUrl;
        if (is_string($source)) $source = esc_url_raw($source, ['https', 'http']);
        $image = $source ? ['src' => $source, 'alt' => $appearance['imageAlt'] ?? ''] : null;
        $details = array_filter($details, static fn ($field) => !in_array($field['value'], [$imageUrl, $link], true));
        $joinFields = static fn ($fields) => esc_html(implode(' · ', array_map(static fn ($field) => ($field['prefix'] ?? '') . $field['value'] . ($field['suffix'] ?? ''), $fields)));
        $summary = $joinFields($details);
        $metadata = $joinFields(array_filter($item['metadata'] ?? [], static fn ($field) => ($field['value'] ?? '') !== ''));
    @endphp
    @if($heading !== '' || $details !== [])
        @php($heading = $heading !== '' ? $heading : '—')
        @if($archive && in_array($view, ['card', 'newsitem', 'block'], true))
            @php($args = \ModularityJsonRender\Api\PostsList::item($heading, $summary, $link, $image, $appearance['ratio'] ?? '16:9', $metadata))
            @if($view === 'card')
                @php(ob_start())
                @include('post.card', $args)
                {!! \ModularityJsonRender\Api\PostsList::card(ob_get_clean(), $index, $columnClasses, $appearance['ratio'] ?? '16:9') !!}
            @else
                <div class="mjr-layout__item {{ $columnClasses }}" data-js-pagination-item data-json-record-index="{{ $index }}">
                    @include('post.' . $view, $args)
                    @if($view === 'block')
                        @include('visual-details')
                    @endif
                </div>
            @endif
        @elseif($view === 'card')
            @card(['heading' => esc_html($heading), 'content' => $summary, 'meta' => $metadata, 'link' => $link, 'image' => $image ?? false, 'ratio' => $appearance['ratio'] ?? '16:9', 'context' => ['archive', 'archive.list', 'archive.list.card'], 'containerAware' => true, 'classList' => ['u-height--100', 'mjr-layout__item', ...explode(' ', $columnClasses)], 'attributeList' => ['data-js-pagination-item' => true, 'data-json-record-index' => $index]])
            @endcard
        @else
        <div class="mjr-layout__item {{ $columnClasses }}" data-js-pagination-item data-json-record-index="{{ $index }}">
            @if($view === 'box')
                @box(['heading' => esc_html($heading), 'image' => $source instanceof \ComponentLibrary\Integrations\Image\ImageInterface ? $source : ($image ?? false), 'link' => $link, 'content' => $summary, 'classList' => ['u-height--100']])
                @endbox
            @elseif($view === 'block')
                @block(['heading' => esc_html($heading), 'image' => $image ?? false, 'link' => $link, 'ratio' => $appearance['ratio'] ?? '16:9', 'context' => ['archive', 'archive.list', 'archive.list.block'], 'classList' => ['t-archive-block', 'u-height--100']])
                @endblock
                @include('visual-details')
            @elseif($view === 'collection')
                @collection__item(['containerAware' => true, 'bordered' => true, 'link' => $link])
                    @if($image)
                        @slot('before')
                            @image($image)@endimage
                        @endslot
                    @endif
                    @typography(['element' => 'h3', 'variant' => 'h4']){{ $heading }}@endtypography
                    @include('visual-details')
                @endcollection__item
            @elseif($view === 'newsitem')
                @newsItem(['heading' => esc_html($heading), 'content' => $summary, 'image' => $image, 'link' => $link, 'context' => ['archive', 'archive.list', 'archive.list.news-item']])
                @endnewsItem
            @else
                <article class="archive-compressed__article c-article">
                    @if($image)
                        @image($image)@endimage
                    @endif
                    @typography(['element' => 'h3', 'variant' => 'h4'])
                        @if($link)<a href="{{ $link }}">{{ $heading }}</a>@else{{ $heading }}@endif
                    @endtypography
                    @include('visual-details')
                </article>
            @endif
        </div>
        @endif
    @endif
@endforeach
