<?php

namespace ModularityJsonRender\Module;

use ModularityJsonRender\Api\Config;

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
        $data['explorer'] = $options['explorer'];
        $data['explorerUrl'] = rest_url(MODULARITYJSONRENDER_ENDPOINT . 'explore');
        $data['classes'] = implode(' ', apply_filters('Modularity/Module/Classes', ['box', 'box-panel'], $this->post_type, $this->args));

        $data['lang'] = (object) [
            'configurationTitle' => $this->nameSingular,
            'configurationMessage' => __('Load an API URL in the block settings, then choose the fields to show.', 'modularity-json-render'),
        ];
        $data['hasContent'] = !empty($data['url']) && !empty($data['view']) && (!empty($data['headings']) || !empty($data['explorer']));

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
        $script = 'assets/front/explorer.js';
        wp_enqueue_script('mod-json-render-explorer', MODULARITYJSONRENDER_URL . '/' . $script, [], filemtime(MODULARITYJSONRENDER_PATH . $script), true);
        wp_localize_script('mod-json-render-explorer', 'modJsonExplorerLabels', [
            'filter' => __('Filter records', 'modularity-json-render'),
            'reset' => __('Reset filters', 'modularity-json-render'),
            'all' => __('All', 'modularity-json-render'),
            'minimum' => __('Minimum group size', 'modularity-json-render'),
            'groupBy' => __('Group by', 'modularity-json-render'),
            'group' => __('group', 'modularity-json-render'),
            'groups' => __('groups', 'modularity-json-render'),
            'record' => __('record', 'modularity-json-render'),
            'records' => __('records', 'modularity-json-render'),
            'loading' => __('Loading results…', 'modularity-json-render'),
            'empty' => __('No results match the selection.', 'modularity-json-render'),
            'error' => __('Results could not be loaded.', 'modularity-json-render'),
            'sort' => __('Sort by', 'modularity-json-render'),
            'ascending' => __('Ascending', 'modularity-json-render'),
            'descending' => __('Descending', 'modularity-json-render'),
            'tooLarge' => __('The API returned more than 10,000 records. Narrow the source query to use interactive results.', 'modularity-json-render'),
            'limited' => __('Showing the first %s matching records.', 'modularity-json-render'),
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
                'Settings' => __('Settings', 'modularity-json-render'),
                'Add another %s' => __('Add another %s', 'modularity-json-render'),
                'Image' => __('Image', 'modularity-json-render'),
                'Invalid image URL' => __('Invalid image URL', 'modularity-json-render'),
                'Remove formatter' => __('Remove formatter', 'modularity-json-render'),
                'Example' => __('Example', 'modularity-json-render'),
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

                'To show the same field more than once, add another field and choose it.' => __('To show the same field more than once, add another field and choose it.', 'modularity-json-render'),
                'Add %s to %s' => __('Add %s to %s', 'modularity-json-render'),
                'Remove %s from %s' => __('Remove %s from %s', 'modularity-json-render'),
                'Find a field' => __('Find a field', 'modularity-json-render'),
                'Where should this information appear?' => __('Where should this information appear?', 'modularity-json-render'),
                'Choose where the information should appear, then click a field below. You can also drag a field onto the preview.' => __('Choose where the information should appear, then click a field below. You can also drag a field onto the preview.', 'modularity-json-render'),
                'No matching fields found. Try another search or record.' => __('No matching fields found. Try another search or record.', 'modularity-json-render'),
                'Your selection' => __('Your selection', 'modularity-json-render'),
                'Load data and choose a collection containing records to continue.' => __('Load data and choose a collection containing records to continue.', 'modularity-json-render'),
                'Choose how the records will look on the page.' => __('Choose how the records will look on the page.', 'modularity-json-render'),
                'Images and appearance' => __('Images and appearance', 'modularity-json-render'),
                'Optional: let visitors filter or group the records that remain after your source rules.' => __('Optional: let visitors filter or group the records that remain after your source rules.', 'modularity-json-render'),
                'Filter source records' => __('Filter source records', 'modularity-json-render'),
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
                'source' => __('Connect a JSON source', 'modularity-json-render'),
                'url' => __('API URL', 'modularity-json-render'),
                'load' => __('Load data', 'modularity-json-render'),
                'loading' => __('Loading data…', 'modularity-json-render'),
                'loaded' => __('Data loaded. Select a collection and map its fields.', 'modularity-json-render'),
                'urlChanged' => __('Load the new URL to refresh the sample.', 'modularity-json-render'),
                'invalidUrl' => __('Enter a valid HTTP or HTTPS API URL.', 'modularity-json-render'),
                'loadError' => __('Could not load a JSON object or array from this URL.', 'modularity-json-render'),
                'configure' => __('Configure the output', 'modularity-json-render'),
                'collection' => __('Record collection', 'modularity-json-render'),
                'root' => __('Whole response', 'modularity-json-render'),
                'view' => __('Display style', 'modularity-json-render'),
                'list' => __('List', 'modularity-json-render'),
                'table' => __('Table', 'modularity-json-render'),
                'accordion' => __('Accordion', 'modularity-json-render'),
                'accordiontable' => __('Accordion table', 'modularity-json-render'),
                'card' => __('Card', 'modularity-json-render'),
                'box' => __('Box', 'modularity-json-render'),
                'block' => __('Block', 'modularity-json-render'),
                'columns' => __('Number of columns', 'modularity-json-render'),
                'image' => __('Public image URL field', 'modularity-json-render'),
                'imageAlt' => __('Image alternative text field', 'modularity-json-render'),
                'link' => __('Public link URL field', 'modularity-json-render'),
                'ratio' => __('Image ratio', 'modularity-json-render'),
                'collection' => __('Collection', 'modularity-json-render'),
                'compressed' => __('Compressed', 'modularity-json-render'),
                'newsitem' => __('News item', 'modularity-json-render'),
                'sample' => __('Sample record', 'modularity-json-render'),
                'sampleOf' => __('Record %1$s of %2$s', 'modularity-json-render'),
                'back' => __('Previous record', 'modularity-json-render'),
                'forward' => __('Next record', 'modularity-json-render'),
                'searchField' => __('Find a field', 'modularity-json-render'),
                'moreFields' => __('Showing 20 fields. Search to find other fields.', 'modularity-json-render'),
                'mapTo' => __('Map fields to', 'modularity-json-render'),
                'addSample' => __('Add %s', 'modularity-json-render'),
                'dropHeading' => __('Drop a field to add a heading', 'modularity-json-render'),
                'dropContent' => __('Drop a field to add details', 'modularity-json-render'),
                'explorer' => __('Interactive results', 'modularity-json-render'),
                'enableExplorer' => __('Enable filters and grouped results', 'modularity-json-render'),
                'minimum' => __('Minimum group size', 'modularity-json-render'),
                'allowRows' => __('Allow individual records', 'modularity-json-render'),
                'allowRowsHelp' => __('Visitors can see the individual values for mapped headings and details.', 'modularity-json-render'),
                'filters' => __('Public filters', 'modularity-json-render'),
                'selectMultiple' => __('Hold Ctrl or Command to select more than one field.', 'modularity-json-render'),
                'publicLabel' => __('Public label for %s', 'modularity-json-render'),
                'groups' => __('Group by tabs', 'modularity-json-render'),
                'metrics' => __('Statistics', 'modularity-json-render'),
                'metric' => __('Add statistic', 'modularity-json-render'),
                'removeMetric' => __('Remove statistic', 'modularity-json-render'),
                'operation' => __('Calculation', 'modularity-json-render'),
                'decimals' => __('Decimal places', 'modularity-json-render'),
                'min' => __('Minimum', 'modularity-json-render'),
                'p10' => __('10th percentile', 'modularity-json-render'),
                'median' => __('Median', 'modularity-json-render'),
                'mean' => __('Mean', 'modularity-json-render'),
                'p90' => __('90th percentile', 'modularity-json-render'),
                'max' => __('Maximum', 'modularity-json-render'),
                'chooseField' => __('Choose a field', 'modularity-json-render'),
                'requireGroup' => __('Select a grouping field or allow individual records to display results.', 'modularity-json-render'),
                'privacyNote' => __('A minimum group size does not anonymize data. Choose only fields and statistics approved for public release.', 'modularity-json-render'),
                'heading' => __('Headings', 'modularity-json-render'),
                'content' => __('Expanded content', 'modularity-json-render'),
                'field' => __('JSON field', 'modularity-json-render'),
                'label' => __('Label', 'modularity-json-render'),
                'prefix' => __('Prefix', 'modularity-json-render'),
                'suffix' => __('Suffix', 'modularity-json-render'),
                'date' => __('Date format', 'modularity-json-render'),
                'none' => __('None', 'modularity-json-render'),
                'add' => __('Add field', 'modularity-json-render'),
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
            'explorer' => $config->getExplorer(),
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
