<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

use PHPUnit\Framework\TestCase;
use WpService\Implementations\FakeWpService;

final class ImageSideloadTest extends TestCase
{
    private const URL = 'https://cdn.example.test/photo.png';
    private const HOSTS = ['cdn.example.test'];

    public function testOnlyConfiguredHttpsHostsAreEligible(): void
    {
        self::assertTrue(ImageDownload::allowed(self::URL . '?v=3', self::HOSTS));
        foreach ([
            'http://cdn.example.test/photo.png', 'https://cdn.example.test:8080/photo.png',
            'https://user@cdn.example.test/photo.png', 'https://cdn.example.test.evil.test/photo.png',
            'https://cdn.example.test/photo.png#fragment', 'https://127.0.0.1/a',
            'file:///tmp/test', 'https://[::1]/a', 'https://cdn.example.test\\@other.test/a',
        ] as $url) self::assertFalse(ImageDownload::allowed($url, self::HOSTS), $url);
        self::assertFalse(ImageDownload::allowed('https://127.0.0.1/a', ['127.0.0.1']));
    }

    public function testNoJobsForUntrustedHostsOrPreviews(): void
    {
        $wp = new FakeWpService(['applyFilters' => self::HOSTS, 'getOption' => 0]);
        $service = new ImageSideload($wp);
        self::assertNull($service->resolve('https://untrusted.test/image.jpg', 1, true));
        self::assertNull($service->resolve(self::URL, 1, false));
        $service->import('https://untrusted.test/image.jpg');
        self::assertArrayNotHasKey('wpScheduleSingleEvent', $wp->methodCalls);
        self::assertArrayNotHasKey('wpTempnam', $wp->methodCalls);
    }

    public function testDirectImagesRequireNoServerDownload(): void
    {
        $wp = new FakeWpService(['applyFilters' => []]);
        self::assertSame(self::URL, (new ImageSideload($wp))->resolve(self::URL, 3, true));
        self::assertArrayNotHasKey('wpScheduleSingleEvent', $wp->methodCalls);
    }

    public function testExistingAttachmentUsesMunicipioDimensionsWithoutUpscaling(): void
    {
        $wp = new FakeWpService([
            'applyFilters' => self::HOSTS, 'getOption' => 42, 'getPostType' => 'attachment',
            'getPostMeta' => hash('sha256', self::URL), 'wpGetAttachmentMetadata' => ['width' => 1500],
            'wpGetAttachmentImageSrc' => ['local.webp', 960, 480, true], 'wpGetAttachmentUrl' => 'full.jpg',
        ]);
        $images = new ImageSideload($wp);
        self::assertSame('local.webp', $images->resolve(self::URL, 3, true));
        self::assertSame('full.jpg', $images->resolve(self::URL, 1, true));
        self::assertSame([42, [960, false]], array_slice($wp->methodCalls['wpGetAttachmentImageSrc'][0], 0, 2));
        self::assertArrayNotHasKey('wpScheduleSingleEvent', $wp->methodCalls);
    }
}
