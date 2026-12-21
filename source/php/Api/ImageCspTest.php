<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

use PHPUnit\Framework\TestCase;

class ImageCspTest extends TestCase
{
    public function testUnrelatedMarkupLeavesDirectivesUntouched(): void
    {
        $csp = new ImageCsp(new \WpService\Implementations\NativeWpService());
        $html = '<p>No module</p>';
        static::assertSame($html, $csp->capture($html));
        $directives = ['img-src' => ["'self'"], 'connect-src' => ['https://api.example.test']];
        static::assertSame($directives, $csp->filter($directives));
    }

    public function testOriginAcceptsOnlySafeExactHttpOrigins(): void
    {
        static::assertSame('https://images.example.test:8443', ImageCsp::origin('https://Images.Example.Test:8443/a.png?x=1'));
        foreach (['javascript:alert(1)', '/image.png', 'https://*.example.test/a', 'https://example.test/a; script-src *', 'https://user@example.test/a', "https://example.test/\r\nX-Test:yes", 'https:example.test/a'] as $invalid) {
            static::assertNull(ImageCsp::origin($invalid), $invalid);
        }
    }
}
