@if($rows !== [])
    @if(!empty($recordsHtml))
        @group(['alignItems' => 'end', 'classList' => ['u-margin__bottom--2']])
            @select([
                'label' => __('Sort by', 'modularity-json-render'),
                'name' => 'record-sort',
                'options' => array_combine(array_map(static fn ($i) => 'sort-' . $i, array_keys($columns)), array_map(static fn ($column) => esc_html($column['label']), $columns)),
                'preselected' => 'sort-0',
                'selectAttributeList' => ['data-mjr-record-sort' => true],
            ])@endselect
            @button([
                'text' => __('Reverse sort order', 'modularity-json-render'),
                'style' => 'outlined',
                'color' => 'primary',
                'attributeList' => ['data-mjr-sort-direction' => true, 'aria-pressed' => 'false'],
            ])@endbutton
        @endgroup
        <div class="mjr-layout mjr-layout--{{ $recordLayout }}" style="--mjr-columns: {{ $recordColumns }}" data-mjr-rows>
            {!! $recordsHtml !!}
        </div>
    @else
        @table(['async' => true, 'showHeader' => false, 'classList' => ['archive-list'], 'context' => ['archive', 'archive.list', 'archive.list.list']])
            @table__head([])
                @table__row([])
                    @foreach($columns as $index => $column)
                        @table__cell(['componentElement' => 'th', 'index' => $index, 'classList' => $column['numeric'] ? ['mjr-numeric'] : []])
                            @button([
                                'text' => esc_html($column['label']),
                                'style' => 'basic',
                                'color' => 'inherit',
                                'size' => 'sm',
                                'attributeList' => ['data-mjr-sort' => $index],
                            ])@endbutton
                        @endtable__cell
                    @endforeach
                @endtable__row
            @endtable__head
            @table__body(['attributeList' => ['data-mjr-rows' => true]])
                @foreach($rows as $index => $row)
                    @table__row(['attributeList' => ['data-json-record-index' => $index]])
                        @foreach($row as $columnIndex => $rawValue)
                            @php($value = $displayRows[$index][$columnIndex] ?? $rawValue)
                            @table__cell([
                                'componentElement' => $columnIndex === 0 ? 'th' : 'td',
                                'index' => $columnIndex,
                                'classList' => $columns[$columnIndex]['numeric'] || is_numeric($value) && !is_string($value) ? ['mjr-numeric'] : [],
                            ])
                                {{ $value === null ? '—' : (is_float($value) || is_int($value) ? number_format_i18n($value, $columns[$columnIndex]['decimals'] ?? 0) : $value) }}
                            @endtable__cell
                        @endforeach
                    @endtable__row
                @endforeach
            @endtable__body
        @endtable
    @endif
@endif
