<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Tests\Unit;

use PhpIpam\Ncm\Condition\ConditionEvaluator;
use PhpIpam\Ncm\Condition\Version;
use PhpIpam\Ncm\DeviceContext;
use PhpIpam\Ncm\NcmException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConditionTest extends TestCase
{
    public function testVersionParsing(): void
    {
        $v = Version::parse('KB.16.10.0010');
        self::assertSame('KB', $v->prefix);
        self::assertSame([16, 10, 10], $v->parts);
        self::assertSame([17, 9, 4], Version::parse('17.09.04a')->parts);
        self::assertSame(0, Version::parse('16.10')->compare(Version::parse('YA.16.10.0000')));
        self::assertSame(1, Version::parse('FL.10.13.1000')->compare(Version::parse('10.9')));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function conditions(): iterable
    {
        yield 'ge true' => ['version >= 16.08', true];
        yield 'ge false' => ['version >= 16.11', false];
        yield 'lt' => ['version < 16.10.0011', true];
        yield 'eq short' => ['version == 16.10.10', true];
        yield 'prefix' => ['prefix == kb', true];
        yield 'prefix ne' => ['prefix != YA', true];
        yield 'model' => ['model == J9850A', true];
        yield 'feature' => ['feature poe', true];
        yield 'feature missing' => ['feature stacked', false];
        yield 'and/or/not' => ['version >= 17 or (feature poe and not feature stacked)', true];
        yield 'precedence' => ['feature stacked and feature poe or prefix == KB', true];
    }

    #[DataProvider('conditions')]
    public function testEvaluate(string $condition, bool $expected): void
    {
        $device = new DeviceContext('m', 'KB.16.10.0010', 'J9850A', ['poe']);
        self::assertSame($expected, (new ConditionEvaluator)->evaluate($condition, $device));
    }

    public function testUnknownFirmwareIsFalse(): void
    {
        $e = new ConditionEvaluator;
        $device = new DeviceContext('m');
        self::assertFalse($e->evaluate('version >= 1', $device));
        self::assertTrue($e->evaluate('not version >= 1', $device));
        self::assertTrue($e->evaluate(null, $device));
    }

    /** @return iterable<string, array{string}> */
    public static function broken(): iterable
    {
        yield 'unknown test' => ['firmware >= 1'];
        yield 'bad operator' => ['model >= X'];
        yield 'missing paren' => ['(feature poe'];
        yield 'trailing' => ['feature poe poe'];
        yield 'empty value' => ['version >='];
    }

    #[DataProvider('broken')]
    public function testSyntaxErrors(string $condition): void
    {
        $this->expectException(NcmException::class);
        (new ConditionEvaluator)->check($condition);
    }
}
