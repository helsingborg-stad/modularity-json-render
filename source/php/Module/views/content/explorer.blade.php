@if(!empty($isJsonRenderPreview))
    {!! $explorerPreviewMarkup ?? '' !!}
    @if(!empty($explorerPreviewError))
        <p>{{ $explorerPreviewError }}</p>
    @elseif(empty($explorerPreview['rows']))
        <p>{{ __('No groups meet the minimum size. Check the grouping fields and minimum.', 'modularity-json-render') }}</p>
    @endif
@else
    <div class="mjr-explorer" data-json-explorer="{{ $id }}" data-endpoint="{{ $explorerUrl }}">
        <div data-mjr-controls></div>
        @typography(['element' => 'p', 'attributeList' => ['role' => 'status', 'data-mjr-status' => true]]){{ __('Loading results…', 'modularity-json-render') }}@endtypography
        <div data-mjr-results></div>
        <noscript>{{ __('Enable JavaScript to filter and sort these results.', 'modularity-json-render') }}</noscript>
    </div>
@endif
