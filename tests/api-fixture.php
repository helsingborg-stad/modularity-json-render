<?php
/**
 * Install this file as a must-use plugin on a disposable WordPress site.
 */
if (!defined('ABSPATH')) {
    exit;
}

add_filter('pre_http_request', static function ($preempt, $args, $url) {
    if ($url === 'https://json-render.invalid/error') {
        return new WP_Error('fixture_unavailable', 'Fixture endpoint is unavailable');
    }

    parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
    $url = explode('?', $url)[0];
    if (!in_array($url, ['https://json-render.invalid/catalog', 'https://json-render.invalid/statistics'], true)) {
        return $preempt;
    }

    if (empty($args['reject_unsafe_urls'])) {
        throw new RuntimeException('JSON Render must validate remote URLs.');
    }

    $entries = $url === 'https://json-render.invalid/catalog' ? [
        ['name' => 'Ada & Co', 'fee' => 'ingenavgift', 'image' => 'https://example.test/ada.jpg', 'updated' => '2025-01-02T03:04:00+02:00', 'stats' => ['stock.count' => 0], 'available' => false, 'note' => '<em>Plain text</em>'],
        ['name' => 'Grace', 'fee' => 'ingenavgift idag', 'image' => 'javascript:alert(1)', 'updated' => '2025-02-03T05:06:00Z', 'stats' => ['stock.count' => 12], 'available' => true, 'note' => 'In stock'],
    ] : [
        ['name' => 'Avery', 'image' => 'https://example.test/avery.jpg', 'department' => 'Culture', 'role' => 'Advisor', 'age' => 30, 'salary' => 30000, 'hidden' => 'private-data'],
        ['name' => 'Jordan', 'department' => 'Culture', 'role' => 'Advisor', 'age' => 40, 'salary' => 40000, 'hidden' => 'private-data'],
        ['name' => 'Morgan', 'department' => 'Culture', 'role' => 'Specialist', 'age' => 45, 'salary' => 45000, 'hidden' => 'private-data'],
        ['name' => 'Taylor', 'department' => 'Parks', 'role' => 'Advisor', 'age' => 50, 'salary' => 50000, 'hidden' => 'private-data'],
        ['name' => 'Reese', 'department' => 'Parks', 'role' => 'Advisor', 'age' => 60, 'salary' => 60000, 'hidden' => 'private-data'],
        ['name' => 'Quinn', 'department' => 'Parks', 'role' => 'Specialist', 'age' => 55, 'salary' => 55000, 'hidden' => 'private-data'],
        ['name' => 'Casey', 'department' => 'Office', 'role' => 'Specialist', 'age' => 55, 'salary' => 55000, 'hidden' => 'private-data'],
    ];

    if (isset($params['q'])) $entries = array_values(array_filter($entries, static fn ($row) => stripos($row['name'], $params['q']) !== false));
    if (isset($params['dept'])) $entries = array_values(array_filter($entries, static fn ($row) => $row['department'] === $params['dept']));
    if (($params['groupBy'] ?? '') === 'department') $entries = [['name' => 'Grouped by API']];
    $total = count($entries);
    if (isset($params['limit'])) $entries = array_slice($entries, (($params['page'] ?? 1) - 1) * $params['limit'], $params['limit']);
    return [
        'headers' => ['content-type' => 'application/json'],
        'body' => wp_json_encode(['payload' => ['entries' => $entries], 'total' => $total]),
        'response' => ['code' => 200, 'message' => 'OK'],
        'cookies' => [],
    ];
}, 10, 3);
