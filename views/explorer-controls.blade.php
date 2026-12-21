@paper(['classList' => ['s-archive-filter', 'u-margin__bottom--4']])
    @form(['validation' => false, 'method' => 'GET', 'attributeList' => ['data-mjr-filter-form' => true]])
        @group(['justifyContent' => 'space-between', 'alignItems' => 'center', 'classList' => ['u-margin__bottom--2']])
            @typography(['element' => 'h3', 'variant' => 'h4']){{ __('Filter records', 'modularity-json-render') }}@endtypography
            @button(['text' => __('Reset filters', 'modularity-json-render'), 'color' => 'primary', 'style' => 'basic', 'attributeList' => ['data-mjr-reset' => true]])@endbutton
        @endgroup
        <div class="o-grid">
            @foreach($filters as $index => $filter)
                <div class="o-grid-12@xs o-grid-6@sm o-grid-auto@md">
                    @select([
                        'label' => $filter['label'],
                        'name' => 'category-' . $index,
                        'options' => array_combine(array_map(static fn ($i) => 'choice-' . $i, array_keys($filter['options'])), array_map('esc_html', $filter['options'])),
                        'placeholder' => __('All', 'modularity-json-render'),
                        'size' => 'lg',
                        'selectAttributeList' => ['data-mjr-filter' => $index],
                    ])@endselect
                </div>
            @endforeach
            <div class="o-grid-12@xs o-grid-6@sm o-grid-auto@md">
                @field([
                    'label' => __('Minimum group size', 'modularity-json-render'),
                    'name' => 'minimum',
                    'type' => 'number',
                    'size' => 'lg',
                    'value' => (string) $minimum,
                    'fieldAttributeList' => ['data-mjr-minimum' => true, 'min' => $floor, 'max' => 10000, 'step' => 1],
                ])@endfield
            </div>
        </div>
    @endform
@endpaper
@if($views !== [])
    @tabs([
        'id' => $uid,
        'tabs' => array_map(static fn ($title) => ['title' => $title], array_values($views)),
        'attributeList' => ['aria-label' => __('Group by', 'modularity-json-render')],
    ])@endtabs
@endif
