<?php

namespace ModularityJsonRender\Api;

use DOMDocument;
use DOMXPath;
use WpService\WpService;

/** Adds image origins for JSON Render modules actually present in the page markup. */
class ImageCsp
{
    private array $moduleIds = [];

    public function __construct(private WpService $wpService) {}

    public function capture(string $html): string
    {
        $this->moduleIds = [];
        if (!str_contains($html, 'data-js-mod-json-render-container') && !str_contains($html, 'data-mjr-archive')) {
            return $html;
        }
        $document = new DOMDocument();
        if (!@$document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return $html;
        }
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//*[@data-js-mod-json-render-container or @data-mjr-archive]') as $node) {
            foreach (['data-js-mod-json-render-container', 'data-mjr-archive'] as $attribute) {
                $id = $node->getAttribute($attribute);
                if (preg_match('/^[1-9][0-9]*$/D', $id)) {
                    $this->moduleIds[(int) $id] = true;
                }
            }
        }
        return $html;
    }

    public function filter(array $directives): array
    {
        $origins = [];
        $originBytes = 0;
        $redirectChecked = [];
        foreach (array_keys($this->moduleIds) as $id) {
            if (get_post_type($id) !== 'mod-json-render' || get_post_status($id) !== 'publish') {
                continue;
            }
            $config = Config::forPost($this->wpService, $id);
            $map = $config->getFieldMap();
            $archive = $config->getArchive();
            if (!in_array($config->getView(), Config::VISUAL_VIEWS, true) || empty($map['appearance']['image']) || $config->needsMigration()) {
                continue;
            }
            if (($archive['mode'] ?? '') === 'backend') {
                $url = (new ArchiveQuery($archive))->url($config->getUrl(), [], 0, 1);
                $json = FetchData::requestJson($this->wpService, $url);
                $raw = $json === null ? [] : json_decode($json, true);
            } else {
                $raw = (new FetchData($config, $this->wpService))->fetchCached();
            }
            $extractor = new ExtractData($config, $raw);
            foreach ($extractor->getRows() as $row) {
                $imageUrl = $extractor->getField($row, $map['appearance']['image']);
                $origin = self::origin($imageUrl);
                if ($origin !== null && !isset($redirectChecked[$origin])) {
                    $redirectChecked[$origin] = true;
                    $destination = $this->redirectOrigin($imageUrl);
                    if ($destination !== null && $originBytes + strlen($destination) + 1 <= 3500) {
                        $origins[$destination] = true;
                        $originBytes += strlen($destination) + 1;
                    }
                }
                if ($origin !== null && !isset($origins[$origin]) && $originBytes + strlen($origin) + 1 <= 3500) {
                    $origins[$origin] = true;
                    $originBytes += strlen($origin) + 1;
                    if (count($origins) >= 100) {
                        break 2;
                    }
                }
            }
        }
        if ($origins === []) {
            return $directives;
        }
        $existing = is_array($directives['img-src'] ?? null) ? $directives['img-src'] : [];
        $directives['img-src'] = array_values(array_unique(array_merge(array_diff($existing, ["'none'"]), array_keys($origins))));
        return $directives;
    }

    private function redirectOrigin(string $url): ?string
    {
        $key = 'mjr_img_redirect_' . hash('sha256', $url);
        $cached = get_transient($key);
        if (is_string($cached)) {
            return $cached !== '' ? $cached : null;
        }
        $response = wp_safe_remote_head($url, ['timeout' => 3, 'redirection' => 0]);
        $status = wp_remote_retrieve_response_code($response);
        $location = wp_remote_retrieve_header($response, 'location');
        $destination = null;
        if ($status >= 300 && $status < 400 && is_string($location) && $location !== '') {
            $resolved = \WP_Http::make_absolute_url($location, $url);
            if (is_string($resolved) && wp_http_validate_url($resolved)) {
                $destination = self::origin($resolved);
            }
        }
        set_transient($key, $destination ?? '', 300);
        return $destination;
    }

    public static function origin(mixed $url): ?string
    {
        if (!is_string($url) || preg_match('/\s/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || strlen($host) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*$/D', $host) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
