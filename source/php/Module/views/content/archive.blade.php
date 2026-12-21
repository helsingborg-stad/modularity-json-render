@php
    $controls = \ModularityJsonRender\Api\PostsList::archiveControls($fields, $archiveId, $archive->backend, $archive->search);
    $tabs = $archive->tabs;
@endphp
<div data-mjr-archive="{{ $id }}" data-endpoint="{{ $archiveUrl }}" data-size="{{ $archive->size }}"
    @if(!$archive->backend) js-filter-container="{{ $archiveId }}" @endif>
    @if(!$archive->backend)
        <input type="hidden" js-filter-input="{{ $archiveId }}">
        <div hidden data-js-filter-select-container="{{ $archiveId }}">
            @foreach($facets as $index => $codes)
                <i data-js-filter-item data-row="{{ $index }}"
                    @foreach($fields as $i => $field)
                        data-facet-{{ $i }}=",opt-{{ $codes[$i] ?? '' }}"
                    @endforeach
                ></i>
            @endforeach
        </div>
    @endif
    @if($tabs)
        @foreach($tabs as $tab)
            @php($filterIndex = array_search($tab['filterPath'] ?? '', array_column($fields, 'key'), true))
            <input type="hidden" data-mjr-preset="{{ $filterIndex === false ? 'client' : $filterIndex }}" value="{{ $archive->backend ? '' : ($tab['value'] ?? '') }}">
        @endforeach
        @tabs([
            'id' => $archiveId,
            'tabs' => array_map(static fn ($tab) => ['title' => $tab['label']], $tabs),
            'attributeList' => ['aria-label' => __('Filter records', 'modularity-json-render')],
        ])@endtabs
    @endif
    <div data-mjr-archive-body>
        @if($controls['extra'])
            <div class="o-grid u-margin__bottom--2">
                @foreach($controls['extra'] as $i => $field)
                    <div class="o-grid-12@xs o-grid-auto@md">
                        @field([
                            'label' => $field['label'], 'type' => $field['type'], 'name' => $archiveId . '-' . $i,
                            'fieldAttributeList' => ['data-mjr-param' => $i, 'maxlength' => 100],
                        ])@endfield
                    </div>
                @endforeach
            </div>
        @endif
        @if((!$archive->backend && $archive->search) || $fields)
            @include('parts.filters', $controls)
        @endif
        <div class="mjr-results-line u-margin__y--2">
            @typography(['element' => 'p', 'attributeList' => ['role' => 'status']])@endtypography
            @if($archive->backend)
                <span data-mjr-retry hidden>
                    @button(['text' => __('Try again', 'modularity-json-render'), 'style' => 'outlined', 'size' => 'sm'])@endbutton
                </span>
            @endif
        </div>
        <div data-mjr-output>
            @includeFirst(['content.' . $view, 'content.visual'])
        </div>
        @if($archive->paged)
            <div data-mjr-pages hidden>
                @pagination(['useJS' => true, 'perPage' => $archive->size, 'current' => 1,
                    'classList' => ['u-margin__top--4', 'u-display--flex', 'u-justify-content--center']])
                @endpagination
            </div>
        @endif
    </div>
    @if($archive->backend)
        @include('async-assets')
    @endif
</div>
