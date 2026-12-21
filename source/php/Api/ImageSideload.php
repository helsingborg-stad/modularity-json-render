<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

use ComponentLibrary\Integrations\Image\Image;
use ComponentLibrary\Integrations\Image\ImageInterface;
use Municipio\Integrations\Component\ImageFocusResolver;
use Municipio\Integrations\Component\ImageResolver;
use WpService\WpService;

final class ImageSideload
{
    public const HOOK = 'mod_json_render_import_image';
    private const MAX_EDGE = 1920;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private array $hosts;

    public function __construct(private WpService $wp)
    {
        $this->hosts = (array) $wp->applyFilters('Modularity/JsonRender/ImageHosts', []);
    }

    public function enabled(): bool
    {
        return $this->hosts !== [];
    }

    /** Preserve direct browser images on sites that have not enabled imports. */
    public function resolve(string $url, int $columns, bool $queue, ?string $alt = null): ImageInterface|string|null
    {
        if (!$this->enabled()) return $url;
        if (!ImageDownload::allowed($url, $this->hosts)) return null;
        $hash = hash('sha256', $url);
        $id = $this->attachment($hash);
        if ($id) {
            $meta = $this->wp->wpGetAttachmentMetadata($id);
            $maxWidth = min(self::MAX_EDGE, (int) ($meta['width'] ?? 0));
            if ($maxWidth > 0 && class_exists(Image::class) && class_exists(ImageResolver::class) && class_exists(ImageFocusResolver::class)) {
                // Use the same candidate sizes, focus handling and placeholder as PostObject::getImage().
                $size = [$maxWidth, false];
                // Alternative text belongs to this occurrence, not the shared attachment.
                $resolver = new class ($alt) extends ImageResolver {
                    public function __construct(private ?string $alt) {}
                    public function getImageAltText(int $id): ?string
                    {
                        return $this->alt ?? parent::getImageAltText($id);
                    }
                };
                return Image::factory($id, $size, $resolver, new ImageFocusResolver([
                    'id' => $id,
                    'ratio' => $size,
                ]));
            }
            $width = [1 => 1920, 2 => 1280, 3 => 960, 4 => 768][$columns] ?? 960;
            if (($meta['width'] ?? 0) <= $width) return $this->wp->wpGetAttachmentUrl($id) ?: null;
            // Municipio builds ImageContract in its image_downsize filter.
            $src = $this->wp->wpGetAttachmentImageSrc($id, [$width, false]);
            return $src[0] ?? null;
        }
        if ($queue && !$this->wp->getTransient('mjr_pending_' . $hash)) {
            $budget = 'mjr_imports_' . intdiv(time(), 3600);
            $count = (int) $this->wp->getTransient($budget);
            if ($count < 60 && $this->wp->wpScheduleSingleEvent(time() + $count * 5, self::HOOK, [$url]) === true) {
                $this->wp->setTransient($budget, $count + 1, 3600);
                $this->wp->setTransient('mjr_pending_' . $hash, 1, 3600);
            }
        }
        return null;
    }

    private function attachment(string $hash): int
    {
        $id = (int) $this->wp->getOption('mjr_image_' . $hash, 0);
        return $id && $this->wp->getPostType($id) === 'attachment'
            && $this->wp->getPostMeta($id, '_mjr_source_hash', true) === $hash ? $id : 0;
    }

    public function import(string $url): void
    {
        if (!ImageDownload::allowed($url, $this->hosts)) return;
        $hash = hash('sha256', $url);
        $lock = 'mjr_lock_' . $hash;
        $started = (int) $this->wp->getOption($lock, 0);
        if ($started && $started < time() - 900) $this->wp->deleteOption($lock);
        if (!$this->wp->addOption($lock, time(), '', false)) return;
        $file = '';
        try {
            if ($this->attachment($hash)) return;
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $file = $this->wp->wpTempnam('mjr-' . $hash);
            if (!$file || !ImageDownload::fetch($url, $this->hosts, $file)) return;
            $this->store($file, $hash);
        } finally {
            if ($file && is_file($file)) $this->wp->wpDeleteFile($file);
            $this->wp->deleteOption($lock);
        }
    }

    /** Re-encode the validated raster. Only the editor output enters uploads. */
    public function store(string $file, string $hash): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $hash) || filesize($file) > ImageDownload::MAX_BYTES) return;
        $mime = $this->wp->wpGetImageMime($file);
        if (!isset(self::TYPES[$mime])) return;
        $size = $this->wp->wpGetimagesize($file);
        if (!$size || min($size[0], $size[1]) < 1 || max($size[0], $size[1]) > 12000 || $size[0] * $size[1] > 24000000) return;
        $editor = $this->wp->wpGetImageEditor($file);
        if ($editor instanceof \WP_Error) return;
        if ($editor->maybe_exif_rotate() instanceof \WP_Error) return;
        if (max($size[0], $size[1]) > self::MAX_EDGE
            && $editor->resize(self::MAX_EDGE, self::MAX_EDGE, false) instanceof \WP_Error) return;
        $editor->set_quality(85);
        $extension = self::TYPES[$mime];
        $output = $file . '.' . $extension;
        try {
            $saved = $editor->save($output, $mime);
            if ($saved instanceof \WP_Error || !is_file($output) || filesize($output) > ImageDownload::MAX_BYTES
                || max($saved['width'], $saved['height']) > self::MAX_EDGE || $this->wp->wpGetImageMime($output) !== $mime) return;
            $id = $this->wp->mediaHandleSideload([
                'name' => 'mjr-' . $hash . '.' . $extension,
                'tmp_name' => $output, 'size' => filesize($output), 'error' => 0, 'type' => $mime,
            ], 0, null, ['meta_input' => ['_mjr_source_hash' => $hash]]);
            if (is_int($id) && $id > 0) {
                $this->wp->updateOption('mjr_image_' . $hash, $id, false);
                $this->wp->deleteTransient('mjr_pending_' . $hash);
            }
        } finally {
            if (is_file($output)) $this->wp->wpDeleteFile($output);
        }
    }
}
