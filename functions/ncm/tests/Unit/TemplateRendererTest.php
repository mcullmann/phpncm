<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Tests\Unit;

use PhpIpam\Ncm\Template\TemplateException;
use PhpIpam\Ncm\Template\TemplateRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TemplateRendererTest extends TestCase
{
    /** @return iterable<string, array{string, array<string, mixed>, string}> */
    public static function cases(): iterable
    {
        yield 'plain' => ['vlan {id}', ['id' => '10'], 'vlan 10'];
        yield 'optional set' => ['ntp server {ip}[ min-poll {min}]', ['ip' => '1.2.3.4', 'min' => '6'], 'ntp server 1.2.3.4 min-poll 6'];
        yield 'optional unset' => ['ntp server {ip}[ min-poll {min}]', ['ip' => '1.2.3.4'], 'ntp server 1.2.3.4'];
        yield 'optional before mandatory' => ['ntp server [vrf {vrf} ]{ip}', ['ip' => '1.2.3.4'], 'ntp server 1.2.3.4'];
        yield 'optional before mandatory set' => ['ntp server [vrf {vrf} ]{ip}', ['ip' => '1.2.3.4', 'vrf' => 'mgmt'], 'ntp server vrf mgmt 1.2.3.4'];
        yield 'parameter first' => ['{proto} running-config {dest}', ['proto' => 'tftp', 'dest' => 'x'], 'tftp running-config x'];
        yield 'glued placeholders' => ['copy running-config {proto}{dest}', ['proto' => 'tftp:', 'dest' => '//x/y'], 'copy running-config tftp://x/y'];
        yield 'nested' => ['a[ b {x}[ c {y}]]', ['x' => '1'], 'a b 1'];
        yield 'nested all' => ['a[ b {x}[ c {y}]]', ['x' => '1', 'y' => '2'], 'a b 1 c 2'];
        yield 'nested outer unset' => ['a[ b {x}[ c {y}]]', ['y' => '2'], 'a'];
        yield 'list default join' => ['ip name-server {servers}', ['servers' => ['1.1.1.1', '9.9.9.9']], 'ip name-server 1.1.1.1 9.9.9.9'];
        yield 'list custom join' => ['servers {s|join:,}', ['s' => ['a', 'b']], 'servers a,b'];
        yield 'upper' => ['x {v|upper}', ['v' => 'ab'], 'x AB'];
        yield 'escapes' => ['echo \\[x\\] \\{y\\}', [], 'echo [x] {y}'];
        yield 'empty string is unset' => ['a[ {x}]', ['x' => ''], 'a'];
        yield 'whole line optional' => ['[name "{name}"]', [], ''];
    }

    #[DataProvider('cases')]
    public function testRender(string $template, array $values, string $expected): void
    {
        self::assertSame($expected, (new TemplateRenderer)->render($template, $values));
    }

    public function testMissingMandatoryValue(): void
    {
        $this->expectException(TemplateException::class);
        $this->expectExceptionMessage("Missing value for 'ip'");
        (new TemplateRenderer)->render('ntp server {ip}', []);
    }

    /** @return iterable<string, array{string}> */
    public static function broken(): iterable
    {
        yield 'unclosed group' => ['a [b {x}'];
        yield 'stray close' => ['a ] b'];
        yield 'unclosed placeholder' => ['a {x'];
        yield 'bad name' => ['a {X-Y}'];
        yield 'unknown filter' => ['a {x|shell}'];
        yield 'dangling backslash' => ['a \\'];
    }

    #[DataProvider('broken')]
    public function testBrokenTemplates(string $template): void
    {
        $this->expectException(TemplateException::class);
        (new TemplateRenderer)->render($template, ['x' => '1']);
    }

    public function testLineBreakInValueIsRefused(): void
    {
        $this->expectException(TemplateException::class);
        (new TemplateRenderer)->render('name {x}', ['x' => "a\nusername evil"]);
    }

    public function testPlaceholders(): void
    {
        self::assertSame(['ip', 'vrf', 'min'], (new TemplateRenderer)->placeholders('ntp {ip}[ vrf {vrf}[ {min}]] {ip}'));
    }
}
