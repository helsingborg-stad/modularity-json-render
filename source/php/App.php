<?php

namespace ModularityJsonRender;

use ModularityJsonRender\Api\Config;
use ModularityJsonRender\Api\Endpoint;
use ModularityJsonRender\Api\ExtractData;
use ModularityJsonRender\Api\Explorer;
use ModularityJsonRender\Api\FetchData;
use ModularityJsonRender\Api\HtmlTransformer;
use ModularityJsonRender\Api\ImageCsp;
use Municipio\Api\RestApiEndpointsRegistry;
use WpService\WpService;
use WpUtilService\Features\Enqueue\EnqueueManager;

class App
{
    public function __construct(
        private WpService $wpService,
        private EnqueueManager $wpEnqueue,
    ) {
        $imageCsp = new ImageCsp($this->wpService);
        add_filter('Website/HTML/output', [$imageCsp, 'capture'], 9);
        add_filter('WpSecurity/Csp', [$imageCsp, 'filter']);

        //Init module
        add_action('init', [$this, 'registerModule']);

        add_action('enqueue_block_editor_assets', [$this, 'editorAttributes'], 100);
        add_filter('register_block_type_args', [$this, 'blockAttributes'], 10, 2);
        add_filter('Modularity/Block/Settings', [$this, 'blockSettings'], 10, 2);
        add_filter('Modularity/Block/acf/json-render/Data', [$this, 'blockData'], 10, 2);

        RestApiEndpointsRegistry::add(new Endpoint($this->wpService));
    }

    /**
     * Register the module
     * @return void
     */
    public function registerModule()
    {
        if (function_exists('modularity_register_module')) {
            modularity_register_module(
                MODULARITYJSONRENDER_PATH . 'source/php/Module/',
                'JsonRender',
            );
        }
    }

    public function editorAttributes(): void
    {
        if (get_current_screen()?->post_type !== 'mod-json-render') {
            return;
        }

        // ACF builds its client block definition separately from WordPress's server registry.
        wp_add_inline_script('acf-blocks', <<<'JS'
wp.hooks.addFilter('blocks.registerBlockType', 'modularity-json-render/attributes', (settings, name) => {
    if (name !== 'acf/mod-json-render') return settings;
    return {
        ...settings,
        attributes: { ...settings.attributes, jsonRenderSettings: { type: 'object' } },
    };
});
JS, 'before');
    }

    public function blockAttributes(array $args, string $name): array
    {
        if ($name === 'acf/mod-json-render') {
            $args['attributes']['jsonRenderSettings'] = ['type' => 'object'];
        }

        return $args;
    }

    public function blockSettings(array $settings, string $slug): array
    {
        if ($slug !== 'json-render') {
            return $settings;
        }

        $render = $settings['render_callback'];
        $settings['render_callback'] = static function ($block, $content, $preview, $postId, $wpBlock) use ($render) {
            $block['jsonRenderPreview'] = $preview && $postId && current_user_can('edit_post', $postId);
            $render($block, $content, $preview, $postId, $wpBlock);
        };

        return $settings;
    }

    public function blockData(array $data, array $block): array
    {
        if (empty($block['jsonRenderPreview'])) {
            return $data;
        }

        $settings = $block['jsonRenderSettings'] ?? null;
        $config = Config::forPost(
            $this->wpService,
            (int) $data['id'],
            is_array($settings) ? $settings : null,
        );
        $data['view'] = $config->getView();
        $data['columns'] = $config->getColumns();
        $headings = $config->getFieldMap()['heading'] ?? [];
        $data['headings'] = is_array($headings) ? array_column($headings, 'heading') : [];
        $data['isJsonRenderPreview'] = true;
        $data['explorer'] = $config->getExplorer();
        $data['hasContent'] = $config->getUrl() !== '' && $data['view'] !== '' && ($data['headings'] !== [] || $data['explorer'] !== []);

        if ($data['hasContent']) {
            $raw = (new FetchData($config, $this->wpService))->fetch();
            $extractor = new ExtractData($config, $raw);
            if ($data['explorer'] !== []) {
                $explorer = new Explorer(
                    $extractor,
                    $data['explorer'],
                    $config->getFieldMap(),
                    __('Count', 'modularity-json-render'),
                    __('Individual records', 'modularity-json-render'),
                );
                try {
                    $data['explorerPreview'] = $explorer->results('', [], 1);
                    if ($data['explorerPreview']['rows'] !== []) {
                        $sample = $data['explorerPreview'];
                        $sample['rows'] = array_slice($sample['rows'], 0, 5);
                        $data['explorerPreviewMarkup'] = modularity_json_renderer_render_blade_view('explorer-results', $sample);
                    }
                } catch (\LengthException) {
                    $data['explorerPreviewError'] = __('The API returned more than 10,000 records. Narrow the source query to use interactive results.', 'modularity-json-render');
                }
            } else {
                $data['previewRows'] = (new HtmlTransformer())->transform(array_slice($extractor->extract(), 0, 5), $config);
            }
        }

        return $data;
    }
}
