@foreach($items as $index => $item)
    @php
        $primary = $item['heading'][0] ?? [];
        $heading = ($primary['prefix'] ?? '') . ($primary['value'] ?? '') . ($primary['suffix'] ?? '');
        $details = array_filter(array_merge(array_slice($item['heading'] ?? [], 1), $item['content'] ?? []), static fn ($field) => ($field['value'] ?? null) !== null && $field['value'] !== '');
        $appearance = $item['appearance'] ?? [];
        $imageUrl = esc_url_raw($appearance['image'] ?? '', ['https', 'http']);
        $link = esc_url_raw($appearance['link'] ?? '', ['https', 'http']);
        $image = $imageUrl ? ['src' => $imageUrl, 'alt' => $appearance['imageAlt'] ?? ''] : null;
        $summary = esc_html(implode(' · ', array_map(static fn ($field) => ($field['prefix'] ?? '') . $field['value'] . ($field['suffix'] ?? ''), $details)));
    @endphp
    @if($heading !== '' || $details !== [])
        @php($heading = $heading !== '' ? $heading : '—')
        @if($view === 'card')
            @card(['heading' => esc_html($heading), 'content' => $summary, 'link' => $link, 'image' => $image ?? false, 'ratio' => $appearance['ratio'] ?? '16:9', 'context' => ['archive', 'archive.list', 'archive.list.card'], 'containerAware' => true, 'classList' => ['u-height--100', 'mjr-layout__item'], 'attributeList' => ['data-js-pagination-item' => true, 'data-json-record-index' => $index]])
            @endcard
        @else
        <div class="mjr-layout__item" data-js-pagination-item data-json-record-index="{{ $index }}">
            @if($view === 'box')
                @box(['heading' => esc_html($heading), 'image' => $image ?? false, 'link' => $link, 'content' => $summary, 'classList' => ['u-height--100']])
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
