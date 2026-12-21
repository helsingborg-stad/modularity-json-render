<?php

declare(strict_types=1);

namespace ModularityJsonRender\Api;

use PHPUnit\Framework\TestCase;

final class ValueFormatterTest extends TestCase
{
    public function testReplacementOnlyMatchesTheExactStringAtItsPosition(): void
    {
        $formatter = new ValueFormatter();
        $replace = ['type' => 'replace', 'from' => 'ingenavgift', 'to' => 'Gratis'];
        self::assertSame('Gratis', $formatter->formatValue('ingenavgift', '', [$replace]));
        foreach (['Ingenavgift', 'ingenavgift ', 'ingenavgift idag', null, false, 0] as $input) {
            self::assertSame($input === false ? 'false' : $input, $formatter->formatValue($input, '', [$replace]));
        }
        self::assertSame('GRATIS', $formatter->formatValue(' ingenavgift ', '', ['trim', $replace, 'upper']));
        self::assertSame('ingenavgift', $formatter->formatValue(' ingenavgift ', '', [$replace, 'trim']));
        self::assertSame('A.*', $formatter->formatValue('A.*', '', [['type' => 'replace', 'from' => '.*', 'to' => 'X']]));
        self::assertSame('ingenavgift', $formatter->formatValue('ingenavgift', '', [['type' => 'replace', 'from' => 'ingenavgift']]));
    }

    public function testOnlyMissingOrEmptyTextUsesFallback(): void
    {
        $formatter = new ValueFormatter();
        $steps = [['type' => 'fallback', 'to' => 'saknas'], 'ucfirst'];
        self::assertSame('Saknas', $formatter->formatValue(null, '', $steps));
        self::assertSame('Saknas', $formatter->formatValue('', '', $steps));
        self::assertSame('0', $formatter->formatValue('0', '', $steps));
        self::assertSame('false', $formatter->formatValue(false, '', $steps));
    }

    public function testAdditionalFormats(): void
    {
        $formatter = new ValueFormatter();
        self::assertSame('Öppet idag', $formatter->formatValue(" Öppet\t  idag  ", '', ['spaces']));
        self::assertSame('2026', $formatter->formatValue('2026-12-21', '', ['year']));
        self::assertSame('12.50', $formatter->formatValue(12.5, '', ['decimal']));
    }
}
