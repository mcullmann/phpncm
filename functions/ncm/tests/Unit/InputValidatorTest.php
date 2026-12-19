<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Tests\Unit;

use PhpIpam\Ncm\Catalog\ParameterDefinition as P;
use PhpIpam\Ncm\Validation\InputValidator;
use PhpIpam\Ncm\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InputValidatorTest extends TestCase
{
    public function testNormalisesTypes(): void
    {
        $defs = [
            'id' => new P('id', 'int', required: true, min: 1, max: 4094),
            'on' => new P('on', 'bool'),
            'ip' => new P('ip', 'ipv4'),
            'mode' => new P('mode', 'enum', values: ['ro', 'rw'], default: 'ro'),
            'dns' => new P('dns', 'list', itemType: 'ip', maxItems: 3),
            'name' => new P('name', 'text'),
        ];
        $v = (new InputValidator)->validate($defs, ['id' => ' 10 ', 'on' => 'yes', 'ip' => '192.0.2.1', 'dns' => '1.1.1.1, 9.9.9.9']);
        self::assertSame(['id' => 10, 'on' => true, 'ip' => '192.0.2.1', 'mode' => 'ro', 'dns' => ['1.1.1.1', '9.9.9.9'], 'name' => null], $v);
    }

    /** @return iterable<string, array{P, mixed, string}> */
    public static function invalid(): iterable
    {
        yield 'newline in text' => [new P('x', 'text'), "a\nb", 'control'];
        yield 'carriage return in name' => [new P('x', 'name'), "a\rb", 'control'];
        yield 'escape in text' => [new P('x', 'text'), "a\x1b[2J", 'control'];
        yield 'quote in text' => [new P('x', 'text'), 'a"b', 'quotes'];
        yield 'backslash in text' => [new P('x', 'text'), 'a\\b', 'quotes'];
        yield 'space in name' => [new P('x', 'name'), 'a b', 'letters'];
        yield 'int range' => [new P('x', 'int', min: 1, max: 4094), '4095', 'at most'];
        yield 'int text' => [new P('x', 'int'), '10; reload', 'whole number'];
        yield 'ip' => [new P('x', 'ipv4'), '1.2.3', 'IPv4'];
        yield 'enum' => [new P('x', 'enum', values: ['ro', 'rw']), 'admin', 'one of'];
        yield 'filename traversal' => [new P('x', 'filename'), '../etc/passwd', 'file name'];
        yield 'max length' => [new P('x', 'text', maxLength: 3), 'abcd', 'longer'];
        yield 'too many items' => [new P('x', 'list', itemType: 'ip', maxItems: 1), '1.1.1.1 2.2.2.2', 'at most'];
        yield 'array for scalar' => [new P('x', 'int'), [1, 2], 'single value'];
    }

    #[DataProvider('invalid')]
    public function testRejects(P $def, mixed $value, string $message): void
    {
        try {
            (new InputValidator)->validate(['x' => $def], ['x' => $value]);
            self::fail('no exception');
        } catch (ValidationException $e) {
            self::assertStringContainsString($message, $e->errors['x']);
        }
    }

    public function testRequiredAndUnknown(): void
    {
        try {
            (new InputValidator)->validate(['id' => new P('id', 'int', required: true)], ['other' => '1']);
            self::fail('no exception');
        } catch (ValidationException $e) {
            self::assertSame(['other' => 'unknown parameter', 'id' => 'is required'], $e->errors);
        }
    }
}
