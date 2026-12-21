<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

use Municipio\Api\RestApiEndpoint;
use WP_REST_Request;
use WP_REST_Response;
use WpService\WpService;

class Endpoint extends RestApiEndpoint
{
    public function __construct(private WpService $wpService)
    {
    }
    private const ROUTE = '/get';

    public function handleRegisterRestRoute(): bool
    {
        $registered = register_rest_route(MODULARITYJSONRENDER_ENDPOINT, self::ROUTE, [
            'methods' => 'GET',
            'callback' => [$this, 'handleRequest'],
            'permission_callback' => '__return_true',
            'args' => [
                'id' => [
                    'required' => true,
                    'validate_callback' => function ($param) {
                        return is_numeric($param);
                    },
                ],
                'html' => [
                    'required' => false,
                ],
            ],
        ]);

        $previewRegistered = register_rest_route(MODULARITYJSONRENDER_ENDPOINT, '/preview', [
            'methods' => 'POST',
            'callback' => [$this, 'preview'],
            'permission_callback' => static function (WP_REST_Request $request): bool {
                $id = (int) $request->get_param('id');

                return get_post_type($id) === 'mod-json-render' && current_user_can('edit_post', $id);
            },
            'args' => [
                'id' => ['type' => 'integer', 'required' => true, 'minimum' => 1],
                'url' => ['type' => 'string', 'required' => true],
            ],
        ]);

        $explorerRegistered = register_rest_route(MODULARITYJSONRENDER_ENDPOINT, '/explore', [
            'methods' => 'GET',
            'callback' => [$this, 'explore'],
            'permission_callback' => '__return_true',
            'args' => [
                'id' => ['type' => 'integer', 'required' => true, 'minimum' => 1],
                'view' => ['type' => 'string', 'default' => ''],
                'minimum' => ['type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 10000],
                'filters' => ['type' => 'string', 'default' => '[]', 'maxLength' => 4000],
                'markup' => ['type' => 'boolean', 'default' => false],
                'controls' => ['type' => 'boolean', 'default' => false],
            ],
        ]);

        return $registered && $previewRegistered && $explorerRegistered;
    }

    public function preview(WP_REST_Request $request): WP_REST_Response
    {
        $json = FetchData::requestJson($this->wpService, trim($request->get_param('url')));

        if ($json === null) {
            return new WP_REST_Response(['error' => 'No JSON object or array received'], 422);
        }

        return new WP_REST_Response(['data' => json_decode($json)], 200);
    }

    public function explore(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        if (get_post_type($id) !== 'mod-json-render' || get_post_status($id) !== 'publish') {
            return new WP_REST_Response(['error' => 'Module unavailable'], 404);
        }

        $config = Config::forPost($this->wpService, $id);
        $settings = $config->getExplorer();
        if ($settings === []) {
            return new WP_REST_Response(['error' => 'Explorer unavailable'], 404);
        }

        $rawData = (new FetchData($config, $this->wpService))->fetchCached();
        if ($rawData === []) {
            return new WP_REST_Response(['error' => 'No data found'], 404);
        }

        $filters = json_decode($request['filters'], true);
        $explorer = new Explorer(
            new ExtractData($config, $rawData),
            $settings,
            $config->getFieldMap(),
            __('Count', 'modularity-json-render'),
            __('Individual records', 'modularity-json-render'),
        );
        try {
            $result = $explorer->results(
                (string) $request['view'],
                is_array($filters) ? $filters : [],
                (int) $request['minimum'],
            );
        } catch (\LengthException) {
            return new WP_REST_Response(['code' => 'dataset_too_large'], 422);
        }

        if ($result['displayRecords'] !== [] && in_array($config->getView(), Config::VISUAL_VIEWS, true)) {
            $result['recordsHtml'] = (new HtmlTransformer())->transform($result['displayRecords'], $config);
            $result['recordLayout'] = $config->getView();
            $result['recordColumns'] = $config->getColumns();
        }
        unset($result['displayRecords']);

        if ($request['markup']) {
            $result['resultsHtml'] = modularity_json_renderer_render_blade_view('explorer-results', $result);
            if ($request['controls']) {
                $result['controlsHtml'] = modularity_json_renderer_render_blade_view('explorer-controls', [
                    ...$result, 'uid' => uniqid('json-render-'),
                ]);
            }
            unset($result['recordsHtml']);
        }

        return new WP_REST_Response($result, 200);
    }

    public function handleRequest(WP_REST_Request $request): WP_REST_Response
    {
        $moduleId = $request->get_param('id');

        if (!$moduleId) {
            return new WP_REST_Response([
                'error' => 'Missing module ID',
            ], 400);
        }

        $id = (int) $moduleId;
        if (get_post_type($id) !== 'mod-json-render'
            || (get_post_status($id) !== 'publish' && !current_user_can('edit_post', $id))) {
            return new WP_REST_Response(['error' => 'Module unavailable'], 404);
        }

        $config = Config::forPost($this->wpService, $id);
        if ($config->getExplorer() !== []) {
            return new WP_REST_Response(['error' => 'Use the explorer endpoint for this module'], 404);
        }
        $rawData = (new FetchData($config, $this->wpService))->fetchCached();

        if (empty($rawData)) {
            return new WP_REST_Response([
                'error' => 'No data found',
            ], 404);
        }

        $data = (new ExtractData($config, $rawData))->extract();

        if ($request->get_param('html') !== null) {
            $data = (new HtmlTransformer())->transform($data, $config);
        }
        
        return new WP_REST_Response($data, 200);
    }
}