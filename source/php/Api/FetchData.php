<?php

namespace ModularityJsonRender\Api;

use WpService\WpService;

class FetchData
{
    public function __construct(
        private ConfigInterface $config,
        private WpService $wpService,
    ) {}

    public function fetch(): array
    {
        $json = self::requestJson($this->wpService, $this->config->getUrl());

        return $json === null ? [] : json_decode($json, true);
    }

    public function fetchCached(): array
    {
        $key = 'mjr_data_' . hash('sha256', $this->config->getUrl());
        $cached = get_transient($key);
        if (is_array($cached)) {
            return $cached;
        }
        $data = $this->fetch();
        if ($data !== []) {
            set_transient($key, $data, 60);
        }
        return $data;
    }

    public static function requestJson(WpService $wpService, string $url): ?string
    {
        if ($url === '') {
            return null;
        }

        $response = $wpService->wpSafeRemoteGet($url, [
            'timeout' => 10,
            'limit_response_size' => 2 * 1024 * 1024,
        ]);
        $status = (int) $wpService->wpRemoteRetrieveResponseCode($response);

        if ($status < 200 || $status >= 300) {
            return null;
        }

        $body = $wpService->wpRemoteRetrieveBody($response);
        $data = json_decode($body);

        return is_object($data) || is_array($data) ? $body : null;
    }
}
