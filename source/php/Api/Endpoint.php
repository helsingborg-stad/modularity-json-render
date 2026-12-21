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

        $archiveRegistered = register_rest_route(MODULARITYJSONRENDER_ENDPOINT, '/explore', [
            'methods' => 'GET',
            'callback' => [$this, 'archive'],
            'permission_callback' => '__return_true',
            'args' => [
                'id' => ['type' => 'integer', 'required' => true, 'minimum' => 1],
                'pageIndex' => ['type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000000],
                'tabIndex' => ['type' => 'integer', 'default' => 0, 'minimum' => 0, 'maximum' => 11],
                'filters' => ['type' => 'string', 'default' => '[]', 'maxLength' => 4000],
            ],
        ]);

        return $registered && $previewRegistered && $archiveRegistered;
    }

    public function preview(WP_REST_Request $request): WP_REST_Response
    {
        $json = FetchData::requestJson($this->wpService, trim($request->get_param('url')));

        if ($json === null) {
            return new WP_REST_Response(['error' => 'No JSON object or array received'], 422);
        }

        return new WP_REST_Response(['data' => json_decode($json)], 200);
    }

    public function archive(WP_REST_Request $request): WP_REST_Response
    {
        $id = (int) $request['id'];
        if (get_post_type($id) !== 'mod-json-render' || get_post_status($id) !== 'publish') {
            return new WP_REST_Response(['error' => 'Module unavailable'], 404);
        }

        $config = Config::forPost($this->wpService, $id);
        $settings = $config->getArchive();
        if (($settings['mode'] ?? '') !== 'backend') {
            return new WP_REST_Response(['code' => 'unavailable'], 404);
        }
        $query = new ArchiveQuery($settings);
        $page = (int) $request['pageIndex'];
        $values = json_decode($request['filters'], true);
        try {
            $url = $query->url($config->getUrl(), is_array($values) ? $values : [], (int) $request['tabIndex'], $page);
        } catch (\InvalidArgumentException) {
            return new WP_REST_Response(['code' => 'invalid_filter'], 400);
        }
        $json = FetchData::requestJson($this->wpService, $url);
        if ($json === null) return new WP_REST_Response(['code' => 'source_error'], 502);
        $raw = json_decode($json, true);
        $data = new ExtractData($config, $raw);
        $items = $data->extract();
        $total = $query->total($data, $raw);
        return new WP_REST_Response([
            'html' => (new HtmlTransformer($this->wpService))->transform($items, $config),
            'count' => count($items),
            'total' => $total,
            'next' => $query->paged && ($total !== null ? $page * $query->size < $total : count($items) >= $query->size),
        ], 200);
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
        if ($config->needsMigration() || $config->getArchive() !== []) {
            return new WP_REST_Response(['error' => 'Module unavailable'], 404);
        }
        $rawData = (new FetchData($config, $this->wpService))->fetchCached();

        if (empty($rawData)) {
            return new WP_REST_Response([
                'error' => 'No data found',
            ], 404);
        }

        $data = (new ExtractData($config, $rawData))->extract();

        if ($request->get_param('html') !== null) {
            $data = (new HtmlTransformer($this->wpService, get_post_status($id) === 'publish'))->transform($data, $config);
        }
        
        return new WP_REST_Response($data, 200);
    }
}