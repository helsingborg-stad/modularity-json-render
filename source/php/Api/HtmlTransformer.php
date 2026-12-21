<?php

namespace ModularityJsonRender\Api;

use WpService\WpService;

class HtmlTransformer {
    public function __construct(private WpService $wp, private bool $queueImages = true) {}

    public function transform(array $data, ConfigInterface $config): string {
        $view = $config->getView();
        if (in_array($view, Config::VISUAL_VIEWS, true)) {
            $columns = $config instanceof Config ? $config->getColumns() : 3;
            $images = new ImageSideload($this->wp);
            foreach ($data as $index => $item) {
                $url = $item['appearance']['image'] ?? null;
                if ($url) {
                    $data[$index]['appearance']['resolvedImage'] = $images->resolve(
                        $url, $columns, $this->queueImages, $item['appearance']['imageAlt'] ?? null
                    );
                }
            }
            return modularity_json_renderer_render_blade_view('visual-items', ['items' => $data, 'view' => $view, 'columns' => $columns]);
        }

        $data = $this->mapHeadings($data, in_array($view, ['list', 'table'], true));

        return modularity_json_renderer_render_blade_view('json-renderer-item-view', [
            'items' => $data ?? [],
            'view' => $view,
        ]);
    }

    private function mapHeadings(array $data, bool $escape): array {
        if (empty($data)) {
            return [];
        }

        foreach ($data as &$item) {
            if (!isset($item['heading']) || !is_array($item['heading'])) {
                continue;
            }

            $item['heading'] = array_map(function (mixed $heading) use ($escape): mixed {
                if (!is_array($heading)) {
                    return $heading;
                }

                $value = $heading['value'] ?? null;
                if ($value === null || $value === '') {
                    return $value;
                }

                $prefix = $heading['prefix'] ?? '';
                $suffix = $heading['suffix'] ?? '';

                if ($escape) {
                    return wp_kses_post((string) $prefix) . esc_html((string) $value) . wp_kses_post((string) $suffix);
                }

                return $prefix . $value . $suffix;
            }, $item['heading']);
        }

        return $data;
    }
}