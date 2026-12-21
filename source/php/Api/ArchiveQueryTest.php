<?php

namespace ModularityJsonRender\Api;

use PHPUnit\Framework\TestCase;

final class ArchiveQueryTest extends TestCase
{
    public function testBackendUsesConfiguredNamesAndEncodesValues(): void
    {
        $query = new ArchiveQuery(['mode' => 'backend', 'parameters' => [
            ['key' => 'q', 'type' => 'search'], ['key' => 'status', 'type' => 'select', 'choices' => "0|Closed\n1|Open"],
        ], 'pageSize' => 5, 'paging' => 'offset', 'pageKey' => 'skip', 'sizeKey' => 'take',
            'presets' => [['label' => 'Area', 'key' => 'area', 'value' => 'North', 'groupKey' => 'groupBy', 'groupValue' => 'city']]]);
        self::assertSame('https://example.test/?a=1&a=2&q=A%26B%3Dx&status=0&area=North&groupBy=city&skip=10&take=5',
            $query->url('https://example.test/?a=1&a=2&skip=3', ['A&B=x', '0', 'extra' => 'x'], 0, 3));
        $this->expectException(\InvalidArgumentException::class);
        $query->url('https://example.test/', ['', 'unknown'], 0, 1);
    }

    public function testOptionLabelsAreSeparateFromValues(): void
    {
        $query = new ArchiveQuery(['mode' => 'backend', 'parameters' => [[
            'key' => 'dept', 'type' => 'select', 'options' => [
                ['value' => 'Parks', 'label' => 'Parks and gardens'],
                ['value' => '0', 'label' => ''],
                ['value' => '', 'label' => 'Incomplete'],
            ],
        ]]]);
        self::assertSame(['Parks' => 'Parks and gardens', 0 => '0'], $query->parameters[0]['options']);
        self::assertSame('https://example.test/items?dept=Parks', $query->url('https://example.test/items', ['Parks'], 0, 1));
    }

    public function testTypedFiltersAndNumberedPages(): void
    {
        $query = new ArchiveQuery([
            'mode' => 'backend',
            'parameters' => [
                ['key' => 'since', 'type' => 'date'],
                ['key' => 'minimum', 'type' => 'number'],
                ['key' => 'area', 'type' => 'text'],
            ],
            'pageKey' => 'page',
        ]);
        self::assertSame('https://example.test/items?since=2024-02-29&minimum=0&area=R%C3%A5%C3%A5&page=2',
            $query->url('https://example.test/items', ['2024-02-29', '0', 'Råå'], 0, 2));
        $this->expectException(\InvalidArgumentException::class);
        $query->url('https://example.test/items', ['2025-02-29'], 0, 2);
    }

    public function testClientOptionsPreserveZeroAndSeparateValuesContainingCommas(): void
    {
        $query = new ArchiveQuery(['mode' => 'client', 'filters' => [['path' => '/place', 'label' => 'Place']]]);
        $config = new Config(new \WpService\Implementations\FakeWpService(), '1', ['fieldMap' => []]);
        $rows = [['place' => 'North, East'], ['place' => 0], ['place' => 'North, East'], []];
        $data = $query->clientData(new ExtractData($config, $rows));
        self::assertSame(['0', 'North, East'], array_values($data['fields'][0]['options']));
        self::assertSame($data['facets'][0], $data['facets'][2]);
        self::assertSame([], $data['facets'][3]);
    }

    public function testOnlyActiveControlsAndSavedParametersReachTheApi(): void
    {
        $query = new ArchiveQuery(['mode' => 'backend', 'pagination' => false, 'search' => false,
            'pageKey' => 'page', 'sizeKey' => 'limit', 'parameters' => [
                ['type' => 'fixed', 'key' => 'lang', 'value' => 'sv'],
                ['type' => 'search', 'key' => 'q'],
            ], 'presets' => [['label' => 'By area', 'parameters' => [
                ['key' => 'groupBy', 'value' => 'area'], ['key' => 'city', 'value' => 'A & B'],
            ]]]]);
        self::assertFalse($query->paged);
        self::assertSame([], $query->parameters);
        self::assertSame('https://example.test/?lang=sv&groupBy=area&city=A%20%26%20B',
            $query->url('https://example.test/', ['override'], 0, 3));
    }
}
