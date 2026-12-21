<?php
/** Run with wp eval-file on a disposable Municipio site. */
use ModularityJsonRender\Api\ImageSideload;
use ModularityJsonRender\Api\ImageCsp;
use WpService\Implementations\NativeWpService;

if (!defined('WP_CLI') || !WP_CLI) exit;
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
add_filter('Modularity/JsonRender/ImageHosts', static fn () => ['cdn.example.test']);
$wp = new NativeWpService();
$service = new ImageSideload($wp);
$url = 'https://cdn.example.test/' . wp_generate_uuid4() . '.jpg';
$hash = hash('sha256', $url);
$file = wp_tempnam('mjr-test.jpg');
$check = static function ($condition, string $message) {
    if (!$condition) throw new RuntimeException($message);
};
try {
    $check($service->resolve($url, 3, false) === null && !wp_next_scheduled(ImageSideload::HOOK, [$url]), 'Preview queued an import');
    $check($service->resolve($url, 3, true) === null && wp_next_scheduled(ImageSideload::HOOK, [$url]), 'Missing job');
    wp_clear_scheduled_hook(ImageSideload::HOOK, [$url]);
    file_put_contents($file, '<svg/>');
    $service->store($file, $hash);
    $check(!get_option('mjr_image_' . $hash), 'Accepted invalid image');
    $bitmap = imagecreatetruecolor(2400, 1200);
    imagejpeg($bitmap, $file);
    clearstatcache();
    $service->store($file, $hash);
    $id = (int) get_option('mjr_image_' . $hash);
    $check($id > 0, 'No attachment');
    $meta = wp_get_attachment_metadata($id);
    $check($meta['width'] === 1920 && $meta['height'] === 960, 'Master not resized');
    $src = $service->resolve($url, 3, true);
    $check($src instanceof \ComponentLibrary\Integrations\Image\ImageInterface, 'Missing responsive image');
    $variants = $src->getContainerQueryData();
    $widths = array_map(static fn ($entry) => $entry['imageSize'][0], $variants);
    $check($widths === [425, 768, 1024, 1440, 1680, 1920], 'Missing image sizes');
    foreach ($variants as $entry) {
        $check(!str_contains($entry['url'], 'cdn.example.test'), 'External candidate');
        $check(str_contains($src->getSrcSet(), $entry['url']), 'Candidate missing from srcset');
    }
    foreach (\ModularityJsonRender\Api\Config::VISUAL_VIEWS as $view) {
        $config = new \ModularityJsonRender\Api\Config($wp, '1', ['view' => $view, 'columns' => 3]);
        $rows = [['heading' => [['value' => 'Local image']], 'appearance' => ['image' => $url, 'imageAlt' => 'Mapped text']]];
        $html = (new \ModularityJsonRender\Api\HtmlTransformer($wp))->transform($rows, $config);
        foreach ($variants as $entry) {
            $check(str_contains($html, basename($entry['url'])), 'Missing variant in ' . $view);
        }
        $check(str_contains($html, 'Mapped text') && !str_contains($html, 'cdn.example.test'), 'Invalid image markup in ' . $view);
    }
    $check(!wp_next_scheduled(ImageSideload::HOOK, [$url]), 'Repeated import');
    $check($service->resolve($url, 3, true)->getSrcSet() === $src->getSrcSet(), 'Variant changed');
    $check($service->resolve('https://other.example.test/a.jpg', 3, true) === null, 'Unapproved image');
    $csp = new ImageCsp($wp);
    $csp->capture('<div data-mjr-archive="1"></div>');
    $check($csp->filter([]) === [], 'Unexpected CSP expansion');
    WP_CLI::success('Imported 2400x1200 as 1920x960. Card widths: ' . implode(', ', $widths));
} finally {
    if (isset($id) && $id) wp_delete_attachment($id, true);
    if (is_file($file)) unlink($file);
    delete_option('mjr_image_' . $hash);
    delete_transient('mjr_pending_' . $hash);
    wp_clear_scheduled_hook(ImageSideload::HOOK, [$url]);
}
