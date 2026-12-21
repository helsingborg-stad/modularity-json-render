<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

use PHPUnit\Framework\TestCase;

/**
 * Unit tests for extraction and mapping pipeline.
 */
class ExtractDataTest extends TestCase
{
    /**
     * Ensures configured heading/content fields are mapped from nested payload data.
     */
    public function testExtractMapsConfiguredFieldsFromNestedData(): void
    {
        // Arrange
        $fieldMap = [
            'itemContainer' => 'items',
            'heading' => [
                [
                    'heading' => 'Name',
                    'prefix' => 'Mr/Ms ',
                    'suffix' => '!',
                    'item' => ['value' => 'profile.name'],
                ],
            ],
            'content' => [
                [
                    'heading' => 'Age',
                    'prefix' => 'Age: ',
                    'suffix' => ' years',
                    'item' => ['value' => 'profile.age'],
                ],
                [
                    'heading' => 'City',
                    'item' => ['value' => 'profile.city'],
                ],
            ],
        ];

        $data = [
            'items' => [
                ['profile' => ['name' => 'Alice', 'age' => 31]],
                ['profile' => ['name' => 'Bob', 'age' => 42]],
            ],
        ];

        $sut = new ExtractData(new InMemoryConfig($fieldMap), $data);

        // Act
        $result = $sut->extract();

        // Assert
        static::assertSame([
            [
                'heading' => [
                    ['label' => 'Name', 'prefix' => 'Mr/Ms ', 'suffix' => '!', 'value' => 'Alice'],
                ],
                'content' => [
                    ['label' => 'Age', 'prefix' => 'Age: ', 'suffix' => ' years', 'value' => 31],
                    ['label' => 'City', 'prefix' => null, 'suffix' => null, 'value' => null],
                ],
            ],
            [
                'heading' => [
                    ['label' => 'Name', 'prefix' => 'Mr/Ms ', 'suffix' => '!', 'value' => 'Bob'],
                ],
                'content' => [
                    ['label' => 'Age', 'prefix' => 'Age: ', 'suffix' => ' years', 'value' => 42],
                    ['label' => 'City', 'prefix' => null, 'suffix' => null, 'value' => null],
                ],
            ],
        ], $result);
    }

    /**
     * Ensures top-level list is used when itemContainer is not configured.
     */
    public function testExtractUsesTopLevelDataWhenItemContainerIsMissing(): void
    {
        // Arrange
        $fieldMap = [
            'heading' => [],
            'content' => [
                [
                    'heading' => 'Name',
                    'item' => ['value' => 'name'],
                ],
            ],
        ];

        $data = [
            ['name' => 'Ada'],
            ['name' => 'Grace'],
        ];

        $sut = new ExtractData(new InMemoryConfig($fieldMap), $data);

        // Act
        $result = $sut->extract();

        // Assert
        static::assertSame([
            [
                'content' => [
                    ['label' => 'Name', 'prefix' => null, 'suffix' => null, 'value' => 'Ada'],
                ],
            ],
            [
                'content' => [
                    ['label' => 'Name', 'prefix' => null, 'suffix' => null, 'value' => 'Grace'],
                ],
            ],
        ], $result);
    }

    /**
     * Ensures empty array is returned when configured container does not exist.
     */
    public function testExtractReturnsEmptyWhenConfiguredContainerDoesNotExist(): void
    {
        // Arrange
        $fieldMap = [
            'itemContainer' => 'missing',
            'heading' => [],
            'content' => [],
        ];

        $data = [
            'items' => [
                ['name' => 'Alice'],
            ],
        ];

        $sut = new ExtractData(new InMemoryConfig($fieldMap), $data);

        // Act
        $result = $sut->extract();

        // Assert
        static::assertSame([], $result);
    }

    /**
     * Ensures headings without a location retain their table column.
     */
    public function testExtractRetainsHeadingsWithoutLocation(): void
    {
        // Arrange
        $fieldMap = [
            'itemContainer' => 'items',
            'heading' => [
                [
                    'heading' => 'Invalid',
                    'item' => ['value' => ''],
                ],
            ],
            'content' => [
                [
                    'heading' => 'Also Invalid',
                    'item' => ['value' => ''],
                ],
            ],
        ];

        $data = [
            'items' => [
                ['profile' => ['name' => 'Alice']],
            ],
        ];

        $sut = new ExtractData(new InMemoryConfig($fieldMap), $data);

        // Act
        $result = $sut->extract();

        // Assert
        static::assertSame([
            [
                'heading' => [
                    ['label' => 'Invalid', 'prefix' => null, 'suffix' => null, 'value' => null],
                ],
                'content' => [],
            ],
        ], $result);
    }

    public function testExtractReadsPointerPathsAndFormatsScalarValues(): void
    {
        $map = [
            'pathFormat' => 'pointer',
            'itemContainer' => '/payload/records',
            'heading' => [
                ['item' => ['value' => '/record.name/a~1b/~0id']],
                ['item' => ['value' => '/available']],
                ['item' => ['value' => '/updated'], 'dateFormat' => 'Y-m-d H:i'],
            ],
        ];
        $data = ['payload' => ['records' => [[
            'record.name' => ['a/b' => ['~id' => 0]],
            'available' => false,
            'updated' => '2025-01-02T03:04:00+02:00',
        ]]]];

        $result = (new ExtractData(new InMemoryConfig($map), $data))->extract();

        static::assertSame([0, 'false', '2025-01-02 01:04'], array_column($result[0]['heading'], 'value'));
    }

    public function testFormatterChainPreservesScalarsAndOrder(): void
    {
        $map = ['pathFormat' => 'pointer', 'heading' => [
            ['item' => ['value' => '/name'], 'formatters' => ['trim', 'ucfirst']],
            ['item' => ['value' => '/count'], 'formatters' => ['number']],
            ['item' => ['value' => '/absent'], 'formatters' => ['upper']],
            ['item' => ['value' => '/date'], 'formatters' => ['date']],
        ]];
        $result = (new ExtractData(new InMemoryConfig($map), [['name' => '  alice  ', 'count' => 0, 'date' => 'invalid']]))->extract();
        static::assertSame(['Alice', '0', null, 'invalid'], array_column($result[0]['heading'], 'value'));
    }

    public function testFormattingCategoriesAndInvalidValues(): void
    {
        $formatter = new ValueFormatter();
        static::assertSame('Äpple', $formatter->formatValue('  äpple ', '', ['trim', 'ucfirst']));
        static::assertSame('ÅÄÖ', $formatter->formatValue('åäö', '', ['upper']));
        static::assertSame('åäö', $formatter->formatValue('ÅÄÖ', '', ['lower']));
        static::assertSame('2025-01-02 01:04', $formatter->formatValue('2025-01-02T03:04:00+02:00', '', ['datetime']));
        static::assertSame('2025-02-30', $formatter->formatValue('2025-02-30', '', ['date']));
        static::assertSame('false', $formatter->formatValue(false, '', ['upper']));
        static::assertSame('No', $formatter->formatValue(false, '', ['boolean']));
        static::assertSame('0.00%', $formatter->formatValue(0, '', ['percent']));
        static::assertSame('12.00 kr', $formatter->formatValue(12, '', ['currency']));
        static::assertNull($formatter->formatValue(null, '', ['trim']));
    }

    public function testImageUrlMustBeAbsoluteHttpOrHttps(): void
    {
        $map = ['pathFormat' => 'pointer', 'appearance' => ['image' => '/image'], 'heading' => [['item' => ['value' => '/name']]]];
        $data = [['name' => 'One', 'image' => 'https://example.test/one.jpg'], ['name' => 'Two', 'image' => 'javascript:alert(1)'], ['name' => 'Three', 'image' => '/relative.jpg']];
        $rows = (new ExtractData(new InMemoryConfig($map), $data))->extract();
        static::assertSame('https://example.test/one.jpg', $rows[0]['appearance']['image']);
        static::assertArrayNotHasKey('appearance', $rows[1]);
        static::assertArrayNotHasKey('appearance', $rows[2]);
    }

    public function testSourceRulesApplyBeforeMappingAndAllowZero(): void
    {
        $map = ['pathFormat' => 'pointer', 'rules' => [
            ['path' => '/city', 'operator' => 'contains', 'value' => 'borg'],
            ['path' => '/count', 'operator' => 'greater', 'value' => '-1'],
        ], 'heading' => [['item' => ['value' => '/city']]]];
        $data = [['city' => 'Helsingborg', 'count' => 0], ['city' => 'Lund', 'count' => 4], ['city' => 'Helsingborg', 'count' => -2]];
        $extractor = new ExtractData(new InMemoryConfig($map), $data);
        static::assertCount(1, $extractor->getRows());
        static::assertSame('Helsingborg', $extractor->extract()[0]['heading'][0]['value']);
    }

    public function testExtractMapsScalarListWithRootField(): void
    {
        $map = ['pathFormat' => 'pointer', 'heading' => [['item' => ['value' => '']]]];
        $result = (new ExtractData(new InMemoryConfig($map), ['Ada', 'Grace']))->extract();

        static::assertSame(['Ada', 'Grace'], array_map(static fn ($row) => $row['heading'][0]['value'], $result));
    }

}

/**
 * In-memory config fixture for extractor tests.
 */
class InMemoryConfig implements ConfigInterface
{
    /**
     * @param array<string, mixed> $fieldMap
     */
    public function __construct(private array $fieldMap)
    {
    }

    /**
     * @return string
     */
    public function getUrl(): string
    {
        return '';
    }

    /**
     * @return string
     */
    public function getView(): string
    {
        return '';
    }

    /**
     * @return array<string, mixed>
     */
    public function getFieldMap(): array
    {
        return $this->fieldMap;
    }
}
