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

    public function testProtectedBlocksNeverBecomeArchives(): void
    {
        foreach ([[], ['allowRows' => false], ['allowRows' => true, 'minimum' => 5]] as $old) {
            $config = new Config(new FakeWpService([]), '123', [
                'explorer' => ['enabled' => true] + $old,
                'archive' => ['mode' => 'client', 'search' => true],
            ]);
            self::assertTrue($config->needsMigration());
            self::assertSame([], $config->getArchive());
        }
        $public = new Config(new FakeWpService([]), '123', [
            'explorer' => ['enabled' => true, 'allowRows' => true, 'minimum' => 0],
        ]);
        self::assertFalse($public->needsMigration());
        self::assertSame('client', $public->getArchive()['mode']);
        self::assertSame([], (new Config(new FakeWpService([]), '123', ['archive' => ['mode' => 'client']]))->getArchive());
    }

    public function testOrderedFieldsOnlyProjectSupportedRoles(): void
    {
        $fields = [];
        foreach (['heading', 'content', 'metadata', 'image', 'heading'] as $i => $role) {
            $fields[] = ['role' => $role, 'item' => ['value' => '/field' . $i], 'heading' => 'Label ' . $i];
        }
        $map = fn ($view) => (new Config(new FakeWpService([]), '123', [
            'view' => $view, 'fieldMap' => ['fields' => $fields],
        ]))->getFieldMap();
        self::assertSame(['Label 0', 'Label 1', 'Label 4'], array_column($map('table')['heading'], 'heading'));
        self::assertSame([], $map('list')['content']);
        self::assertCount(1, $map('list')['heading']);
        self::assertSame('/field3', $map('card')['appearance']['image']);
        self::assertSame('Label 2', $map('card')['metadata'][0]['heading']);
        self::assertSame(['Label 1', 'Label 4'], array_column($map('box')['content'], 'heading'));
    }
}
