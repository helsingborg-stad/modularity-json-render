<?php

namespace ModularityJsonRender\Module;

use ModularityJsonRender\Api\Config;
use ModularityJsonRender\Api\ArchiveQuery;
use ModularityJsonRender\Api\ExtractData;
use ModularityJsonRender\Api\FetchData;
use ModularityJsonRender\Api\HtmlTransformer;

class JsonRender extends \Modularity\Module
{
    public $slug = 'json-render';
    public $supports = [];

    public function init()
    {
        //Define module
        $this->nameSingular = __('Json Render', 'modularity-json-render');
        $this->namePlural = __('Json Renders', 'modularity-json-render');
        $this->description = __('Display data from a JSON API.', 'modularity-json-render');

    }

    public function data(): array
    {
        $id = $this->ID ?: (get_post_type() === 'mod-' . $this->slug ? get_the_ID() : 0);
        $options = $this->getOptions($id);
        $data = $this->getFields();
        $data['headings'] = $this->getHeadingsFromFieldMap($options['fieldMap'] ?? '');
        $data['url'] = $options['url'];
        $data['view'] = $options['view'];
        $data['columns'] = $options['columns'];
        $data['fieldMap'] = $options['fieldMap'];
        $data['id'] = $id;
        $data['archiveUrl'] = rest_url(MODULARITYJSONRENDER_ENDPOINT . 'explore');
        $data['classes'] = implode(' ', apply_filters('Modularity/Module/Classes', ['box', 'box-panel'], $this->post_type, $this->args));

        $data['lang'] = (object) [
            'configurationTitle' => $this->nameSingular,
            'configurationMessage' => __('Load an API URL in the block settings, then choose the fields to show.', 'modularity-json-render'),
        ];
        $data['hasContent'] = !empty($data['url']) && !empty($data['view']) && !empty($data['headings']) && !$options['needsMigration'];

        if ($data['hasContent'] && $options['archive']) {
            $query = new ArchiveQuery($options['archive']);
            $data['archive'] = $query;
            $data['archiveId'] = wp_unique_id('mjr-archive-');
            $data['fields'] = $query->parameters;
            if (!$query->backend) {
                $wp = new \WpService\Implementations\NativeWpService();
                $config = Config::forPost($wp, (int) $id);
                $raw = (new FetchData($config, $wp))->fetchCached();
                $extract = new ExtractData($config, $raw);
                $data = array_merge($data, $query->clientData($extract));
                $html = (new HtmlTransformer($wp, get_post_status($id) === 'publish'))->transform($extract->extract(), $config);
                $tags = new \WP_HTML_Tag_Processor($html);
                while ($tags->next_tag()) {
                    if ($tags->get_attribute('data-json-record-index') !== null) {
                        $tags->set_attribute('js-filter-item', true);
                        $tags->set_attribute('js-filter-data', true);
                    }
                }
                $data['previewRows'] = $tags->get_updated_html();
            }
        }
        return $data;
    }

    private function getHeadingsFromFieldMap(string $fieldMap): array {
        $decodedFieldMap = json_decode($fieldMap, true);
        $headings = [];
        if (!isset($decodedFieldMap['heading']) || !is_array($decodedFieldMap['heading'])) {
            return $headings;
        }
        $headings = array_column($decodedFieldMap['heading'], 'heading');

        return $headings;
    }

    public function template(): string
    {
        return 'json-renderer.blade.php';
    }

    public function script()
    {
        $this->wpEnqueue?->add('js/Front/jsonParser.js');
        $archive = 'assets/front/archive.js';
        wp_enqueue_script('mod-json-render-archive', MODULARITYJSONRENDER_URL . '/' . $archive, [], filemtime(MODULARITYJSONRENDER_PATH . $archive), true);
        wp_localize_script('mod-json-render-archive', 'modJsonArchiveLabels', [
            'record' => __('record', 'modularity-json-render'),
            'records' => __('records', 'modularity-json-render'),
            'loading' => __('Loading results…', 'modularity-json-render'),
            'empty' => __('No results match the selection.', 'modularity-json-render'),
            'error' => __('Results could not be loaded.', 'modularity-json-render'),
        ]);
    }

    public function style()
    {
        $style = 'assets/front/layout.css';
        wp_enqueue_style('mod-json-render-layout', MODULARITYJSONRENDER_URL . '/' . $style, [], filemtime(MODULARITYJSONRENDER_PATH . $style));
    }

    public function adminEnqueue()
    {
        global $post;
        if (!isset($post->post_type) || $post->post_type !== 'mod-' . $this->slug) {
            return;
        }

        $script = 'assets/admin/editor.js';
        wp_enqueue_script(
            'mod-json-render-editor',
            MODULARITYJSONRENDER_URL . '/' . $script,
            ['wp-api-fetch', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-element', 'wp-hooks', 'wp-i18n'],
            filemtime(MODULARITYJSONRENDER_PATH . $script),
            true,
        );
        $style = 'assets/admin/editor.css';
        wp_enqueue_style('mod-json-render-editor', MODULARITYJSONRENDER_URL . '/' . $style, [], filemtime(MODULARITYJSONRENDER_PATH . $style));
        wp_localize_script('mod-json-render-editor', 'modJsonRender', [
            'options' => $this->getOptions($post->ID),
            'postId' => $post->ID,
            'locale' => get_locale(),
            'endpoint' => rest_url(MODULARITYJSONRENDER_ENDPOINT . 'preview'),
            'strings' => [
                'Format' => __('Format', 'modularity-json-render'),
                'Two decimal places' => __('Two decimal places', 'modularity-json-render'),
                'Year' => __('Year', 'modularity-json-render'),
                'Remove extra spaces' => __('Remove extra spaces', 'modularity-json-render'),
                'Show instead' => __('Show instead', 'modularity-json-render'),
                'Value if empty' => __('Value if empty', 'modularity-json-render'),
                'Replace with' => __('Replace with', 'modularity-json-render'),
                'Exact value' => __('Exact value', 'modularity-json-render'),
                'Replace value' => __('Replace value', 'modularity-json-render'),
                'Values' => __('Values', 'modularity-json-render'),
                'Search' => __('Search', 'modularity-json-render'),
                'This statistics block is paused. Load a new URL returning grouped data to start with an empty mapping.' => __('This statistics block is paused. Load a new URL returning grouped data to start with an empty mapping.', 'modularity-json-render'),
                'Cancel' => __('Cancel', 'modularity-json-render'),
                'Record collection' => __('Record collection', 'modularity-json-render'),
                'Data source' => __('Data source', 'modularity-json-render'),
                'Fixed value' => __('Fixed value', 'modularity-json-render'),
                'Expandable rows' => __('Expandable rows', 'modularity-json-render'),
                'Appearance' => __('Appearance', 'modularity-json-render'),
                'Content' => __('Content', 'modularity-json-render'),
                'Advanced' => __('Advanced', 'modularity-json-render'),
                'Add text' => __('Add text', 'modularity-json-render'),
                'Use as' => __('Use as', 'modularity-json-render'),
                'Not shown' => __('Not shown', 'modularity-json-render'),
                'Link' => __('Link', 'modularity-json-render'),
                'Alternative text' => __('Alternative text', 'modularity-json-render'),
                'Metadata' => __('Metadata', 'modularity-json-render'),
                'Title' => __('Title', 'modularity-json-render'),
                'Column' => __('Column', 'modularity-json-render'),
                'Add option' => __('Add option', 'modularity-json-render'),
                'Label' => __('Label', 'modularity-json-render'),
                'API value' => __('API value', 'modularity-json-render'),
                '%s per page' => __('%s per page', 'modularity-json-render'),
                'Add filter' => __('Add filter', 'modularity-json-render'),
                'Search and filters' => __('Search and filters', 'modularity-json-render'),
                'Apply to' => __('Apply to', 'modularity-json-render'),
                'Use unique parameter names without spaces.' => __('Use unique parameter names without spaces.', 'modularity-json-render'),
                'Remove' => __('Remove', 'modularity-json-render'),
                'Add tab' => __('Add tab', 'modularity-json-render'),
                'Preset value' => __('Preset value', 'modularity-json-render'),
                'Tab title' => __('Tab title', 'modularity-json-render'),
                'Preset tabs' => __('Preset tabs', 'modularity-json-render'),
                'Total count path (optional)' => __('Total count path (optional)', 'modularity-json-render'),
                'Items per page' => __('Items per page', 'modularity-json-render'),
                'Page size key' => __('Page size key', 'modularity-json-render'),
                'Leave blank if the API has no pagination.' => __('Leave blank if the API has no pagination.', 'modularity-json-render'),
                'Page or offset key' => __('Page or offset key', 'modularity-json-render'),
                'Offset' => __('Offset', 'modularity-json-render'),
                'Page number' => __('Page number', 'modularity-json-render'),
                'Paging method' => __('Paging method', 'modularity-json-render'),
                'Pagination' => __('Pagination', 'modularity-json-render'),
                'Add parameter' => __('Add parameter', 'modularity-json-render'),
                'Visitor label' => __('Visitor label', 'modularity-json-render'),
                'API key name' => __('API key name', 'modularity-json-render'),
                'Filter – date' => __('Filter – date', 'modularity-json-render'),
                'Filter – number' => __('Filter – number', 'modularity-json-render'),
                'Filter – text' => __('Filter – text', 'modularity-json-render'),
                'Filter – options' => __('Filter – options', 'modularity-json-render'),
                'Parameter type' => __('Parameter type', 'modularity-json-render'),
                'Send searches and filters to the API.' => __('Send searches and filters to the API.', 'modularity-json-render'),
                'Filter and paginate the downloaded results in the browser.' => __('Filter and paginate the downloaded results in the browser.', 'modularity-json-render'),
                'Backend' => __('Backend', 'modularity-json-render'),
                'Client' => __('Client', 'modularity-json-render'),
                'Where should filtering run?' => __('Where should filtering run?', 'modularity-json-render'),
                'Add data' => __('Add data', 'modularity-json-render'),
                'Done' => __('Done', 'modularity-json-render'),
                'Image' => __('Image', 'modularity-json-render'),
                'Invalid image URL' => __('Invalid image URL', 'modularity-json-render'),
                'Formatting' => __('Formatting', 'modularity-json-render'),
                'Add formatter' => __('Add formatter', 'modularity-json-render'),
                'Date and time' => __('Date and time', 'modularity-json-render'),
                'Text' => __('Text', 'modularity-json-render'),
                'Numbers' => __('Numbers', 'modularity-json-render'),
                'Boolean' => __('Boolean', 'modularity-json-render'),
                'Date' => __('Date', 'modularity-json-render'),
                'Time' => __('Time', 'modularity-json-render'),
                'Remove surrounding spaces' => __('Remove surrounding spaces', 'modularity-json-render'),
                'Uppercase first character' => __('Uppercase first character', 'modularity-json-render'),
                'Uppercase' => __('Uppercase', 'modularity-json-render'),
                'Lowercase' => __('Lowercase', 'modularity-json-render'),
                'Number' => __('Number', 'modularity-json-render'),
                'Percent' => __('Percent', 'modularity-json-render'),
                'Currency (SEK)' => __('Currency (SEK)', 'modularity-json-render'),
                'Yes or no' => __('Yes or no', 'modularity-json-render'),

                'Only records matching every rule are shown. Visitors cannot change these rules.' => __('Only records matching every rule are shown. Visitors cannot change these rules.', 'modularity-json-render'),
                'Field' => __('Field', 'modularity-json-render'),
                'Condition' => __('Condition', 'modularity-json-render'),
                'is exactly' => __('is exactly', 'modularity-json-render'),
                'is not' => __('is not', 'modularity-json-render'),
                'contains' => __('contains', 'modularity-json-render'),
                'is greater than' => __('is greater than', 'modularity-json-render'),
                'is less than' => __('is less than', 'modularity-json-render'),
                'Value' => __('Value', 'modularity-json-render'),
                'Remove rule' => __('Remove rule', 'modularity-json-render'),
                'Add rule' => __('Add rule', 'modularity-json-render'),
            ],
            'labels' => [
                'yes' => __('Yes', 'modularity-json-render'),
                'no' => __('No', 'modularity-json-render'),
                'url' => __('API URL', 'modularity-json-render'),
                'load' => __('Load data', 'modularity-json-render'),
                'loading' => __('Loading data…', 'modularity-json-render'),
                'loaded' => __('Data loaded. Select a collection and map its fields.', 'modularity-json-render'),
                'urlChanged' => __('Load the new URL to refresh the sample.', 'modularity-json-render'),
                'invalidUrl' => __('Enter a valid HTTP or HTTPS API URL.', 'modularity-json-render'),
                'loadError' => __('Could not load a JSON object or array from this URL.', 'modularity-json-render'),
                'root' => __('Whole response', 'modularity-json-render'),
                'view' => __('Display style', 'modularity-json-render'),
                'list' => __('List', 'modularity-json-render'),
                'table' => __('Table', 'modularity-json-render'),
                'card' => __('Card', 'modularity-json-render'),
                'box' => __('Box', 'modularity-json-render'),
                'block' => __('Block', 'modularity-json-render'),
                'columns' => __('Number of columns', 'modularity-json-render'),
                'ratio' => __('Image ratio', 'modularity-json-render'),
                'collection' => __('Collection', 'modularity-json-render'),
                'compressed' => __('Compressed', 'modularity-json-render'),
                'newsitem' => __('News item', 'modularity-json-render'),
                'sampleOf' => __('Record %1$s of %2$s', 'modularity-json-render'),
                'back' => __('Previous record', 'modularity-json-render'),
                'forward' => __('Next record', 'modularity-json-render'),
                'searchField' => __('Find a field', 'modularity-json-render'),
                'filters' => __('Public filters', 'modularity-json-render'),
                'content' => __('Expanded content', 'modularity-json-render'),
                'field' => __('JSON field', 'modularity-json-render'),
                'label' => __('Label', 'modularity-json-render'),
                'prefix' => __('Prefix', 'modularity-json-render'),
                'suffix' => __('Suffix', 'modularity-json-render'),
                'none' => __('None', 'modularity-json-render'),
                'up' => __('Move up', 'modularity-json-render'),
                'down' => __('Move down', 'modularity-json-render'),
                'remove' => __('Remove field', 'modularity-json-render'),
                'item' => __('Item', 'modularity-json-render'),
            ],
        ]);
    }

    public function getOptions($postId)
    {
        $config = Config::forPost(new \WpService\Implementations\NativeWpService(), (int) $postId);
        $fieldmap = $config->getFieldMap();
        $options = [
            'url' => $config->getUrl() ?: null,
            'view' => $config->getView() ?: null,
            'columns' => $config->getColumns(),
            'fieldMap' => $fieldmap ? wp_json_encode($fieldmap) : null,
            'archive' => $config->getArchive(),
            'needsMigration' => $config->needsMigration(),
        ];

        return $options;
    }

    /**
     * Available "magic" methods for modules:
     * init()            What to do on initialization
     * data()            Use to send data to view (return array)
     * style()           Enqueue style only when module is used on page
     * script            Enqueue script only when module is used on page
     * adminEnqueue()    Enqueue scripts for the module edit/add page in admin
     * template()        Return the view template (blade) the module should use when displayed
     */
}
