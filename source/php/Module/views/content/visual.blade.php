<div class="mjr-layout mjr-layout--{{ $view }} {{ \ModularityJsonRender\Api\PostsList::grid() }}" @if(empty($archive)) data-js-mod-json-render-container="{{ $id }}" @endif data-js-pagination-container>
    {!! $previewRows ?? '' !!}
</div>
