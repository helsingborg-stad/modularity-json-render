<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

use PHPUnit\Framework\TestCase;
use WpService\Implementations\FakeWpService;

final class ExplorerTest extends TestCase
{
    public function testCombinesFiltersAndComputesNumericDistributions(): void
    {
        $stats = array_map(static fn ($operation) => [
            'path' => '/salary', 'operation' => $operation, 'label' => $operation,
        ], Explorer::OPERATIONS);
        $explorer = $this->explorer(['metrics' => [
            ['path' => '/age', 'operation' => 'mean', 'label' => 'Mean age'],
            ...$stats,
        ]]);

        $result = $explorer->results('0', ['Library', 'Coordinator'], 1);
        static::assertSame(['Library', 2, 35.0, 300.0, 320.0, 400.0, 400.0, 480.0, 500.0], $result['rows'][0]);
        static::assertSame(2, $result['minimum']);
        static::assertSame([], $explorer->results('0', ['Library', 'Coordinator'], 3)['rows']);
        static::assertSame(['Library', 'Parks'], $result['filters'][0]['options']);
        static::assertArrayNotHasKey('records', $result['views']);
        static::assertStringNotContainsString('Private', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function testDoesNotReturnIndividualRowsWithoutExplicitOptIn(): void
    {
        $protected = $this->explorer([]);
        static::assertSame('0', $protected->results('records', [], 1)['view']);

        $public = $this->explorer(['allowRows' => true]);
        $result = $public->results('records', ['Library', 'Coordinator'], 1);
        static::assertSame([['First'], ['Second']], $result['rows']);
        static::assertSame(['Name'], array_column($result['columns'], 'label'));
        static::assertStringNotContainsString('Private', json_encode($result, JSON_THROW_ON_ERROR));
        static::assertSame([], $public->results('records', ['Office'], 1)['rows']);
    }

    public function testSuppressesMetricsWithTooFewNumericValues(): void
    {
        $result = $this->explorer(['metrics' => [
            ['path' => '/partial', 'operation' => 'mean', 'label' => 'Partial'],
        ]])->results('0', ['Library', 'Coordinator'], 2);

        static::assertSame([['Library', 2, null]], $result['rows']);
    }

    public function testRejectsOversizeDatasetsRatherThanReportingPartialStatistics(): void
    {
        $config = new Config(new FakeWpService(), '1', ['fieldMap' => []]);
        $rows = array_fill(0, Explorer::MAX_RECORDS + 1, ['department' => 'Library']);
        $explorer = new Explorer(new ExtractData($config, $rows), [], []);

        $this->expectException(\LengthException::class);
        $explorer->results('', [], 1);
    }

    private function explorer(array $overrides): Explorer
    {
        $config = new Config(new FakeWpService(), '1', ['fieldMap' => [
            'heading' => [['heading' => 'Name', 'item' => ['value' => '/name']]],
        ]]);
        $rows = [
            ['name' => 'First', 'department' => 'Library', 'role' => 'Coordinator', 'age' => 30, 'salary' => 300, 'partial' => 'bad', 'other' => 'Private'],
            ['name' => 'Second', 'department' => 'Library', 'role' => 'Coordinator', 'age' => 40, 'salary' => 500, 'partial' => '4'],
            ['name' => 'Third', 'department' => 'Library', 'role' => 'Specialist', 'age' => 50, 'salary' => 700],
            ['name' => 'Fourth', 'department' => 'Parks', 'role' => 'Coordinator', 'age' => 40, 'salary' => 900],
            ['name' => 'Fifth', 'department' => 'Parks', 'role' => 'Specialist', 'age' => 50, 'salary' => 1100],
            ['name' => 'Sixth', 'department' => 'Office', 'role' => 'Specialist', 'age' => 60, 'salary' => 1300],
        ];

        return new Explorer(
            new ExtractData($config, $rows),
            array_replace([
                'minimum' => 2,
                'filters' => [['path' => '/department', 'label' => 'Department'], ['path' => '/role', 'label' => 'Role']],
                'groups' => [['path' => '/department', 'label' => 'Department']],
            ], $overrides),
            $config->getFieldMap(),
        );
    }
}
