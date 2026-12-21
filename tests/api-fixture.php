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

    if (!in_array($url, ['https://json-render.invalid/catalog', 'https://json-render.invalid/statistics'], true)) {
        return $preempt;
    }

    if (empty($args['reject_unsafe_urls'])) {
        throw new RuntimeException('JSON Render must validate remote URLs.');
    }

    $entries = $url === 'https://json-render.invalid/catalog' ? [
        ['name' => 'Ada & Co', 'image' => 'https://example.test/ada.jpg', 'updated' => '2025-01-02T03:04:00+02:00', 'stats' => ['stock.count' => 0], 'available' => false, 'note' => '<em>Plain text</em>'],
        ['name' => 'Grace', 'image' => 'javascript:alert(1)', 'updated' => '2025-02-03T05:06:00Z', 'stats' => ['stock.count' => 12], 'available' => true, 'note' => 'In stock'],
    ] : [
        ['name' => 'Avery', 'image' => 'https://example.test/avery.jpg', 'department' => 'Culture', 'role' => 'Advisor', 'age' => 30, 'salary' => 30000, 'hidden' => 'private-data'],
        ['name' => 'Jordan', 'department' => 'Culture', 'role' => 'Advisor', 'age' => 40, 'salary' => 40000, 'hidden' => 'private-data'],
        ['name' => 'Morgan', 'department' => 'Culture', 'role' => 'Specialist', 'age' => 45, 'salary' => 45000, 'hidden' => 'private-data'],
        ['name' => 'Taylor', 'department' => 'Parks', 'role' => 'Advisor', 'age' => 50, 'salary' => 50000, 'hidden' => 'private-data'],
        ['name' => 'Reese', 'department' => 'Parks', 'role' => 'Advisor', 'age' => 60, 'salary' => 60000, 'hidden' => 'private-data'],
        ['name' => 'Quinn', 'department' => 'Parks', 'role' => 'Specialist', 'age' => 55, 'salary' => 55000, 'hidden' => 'private-data'],
        ['name' => 'Casey', 'department' => 'Office', 'role' => 'Specialist', 'age' => 55, 'salary' => 55000, 'hidden' => 'private-data'],
    ];

    return [
        'headers' => ['content-type' => 'application/json'],
        'body' => wp_json_encode(['payload' => ['entries' => $entries]]),
        'response' => ['code' => 200, 'message' => 'OK'],
        'cookies' => [],
    ];
}, 10, 3);
