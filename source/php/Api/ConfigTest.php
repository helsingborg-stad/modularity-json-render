<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpService\Implementations\FakeWpService;

class ConfigTest extends TestCase
{
    #[DataProvider('fieldMapProvider')]
    public function testGetFieldMapDecodesStoredAndLegacyEncodedValues(
        mixed $storedFieldMap,
        array $expectedFieldMap
    ): void {
        $config = new Config(new FakeWpService([
            'getPostMeta' => $storedFieldMap,
        ]), '123');

        static::assertSame($expectedFieldMap, $config->getFieldMap());
    }

    public function testBlockSettingsTakePrecedenceAndNormalizeMappings(): void
    {
        $service = new FakeWpService(['getPostMeta' => 'unexpected legacy value']);
        $settings = [
            'url' => 'https://example.test/data',
            'view' => 'accordiontable',
            'fieldMap' => [
                'itemContainer' => '/payload/records',
                'heading' => [
                    ['heading' => 'Name', 'item' => ['value' => '/name']],
                    ['heading' => 'Malformed', 'item' => ['value' => 'profile.name']],
                ],
            ],
        ];

        $config = new Config($service, '123', $settings);

        static::assertSame('https://example.test/data', $config->getUrl());
        static::assertSame('accordiontable', $config->getView());
        static::assertSame('/payload/records', $config->getFieldMap()['itemContainer']);
        static::assertSame(['Name'], array_column($config->getFieldMap()['heading'], 'heading'));
        static::assertArrayNotHasKey('getPostMeta', $service->methodCalls);
    }

    public static function fieldMapProvider(): array
    {
        return [
            'stored JSON' => [
                '{"heading":[]}',
                ['heading' => []],
            ],
            'HTML entity encoded JSON' => [
                '{&quot;heading&quot;:[]}',
                ['heading' => []],
            ],
            'slash escaped JSON' => [
                '{\\"heading\\":[]}',
                ['heading' => []],
            ],
            'invalid JSON' => [
                '{invalid',
                [],
            ],
            'missing meta value' => [
                null,
                [],
            ],
        ];
    }
}
