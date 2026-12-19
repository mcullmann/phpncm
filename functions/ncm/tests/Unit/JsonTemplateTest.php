<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Tests\Unit;

use PhpIpam\Ncm\Template\JsonTemplate;
use PhpIpam\Ncm\Template\TemplateException;
use PHPUnit\Framework\TestCase;

final class JsonTemplateTest extends TestCase
{
    public function testTypedValues(): void
    {
        $body = (new JsonTemplate)->render('{"id": "{id}", "on": "{on}", "list": "{l}"}', ['id' => 10, 'on' => true, 'l' => ['a', 'b']]);
        self::assertSame(['id' => 10, 'on' => true, 'list' => ['a', 'b']], $body);
    }

    public function testValueCannotBreakOutOfString(): void
    {
        $evil = 'a", "admin": true, "x": "b';
        $body = (new JsonTemplate)->render('{"name": "{name}"}', ['name' => $evil]);
        self::assertSame(['name' => $evil], $body);
        self::assertSame('{"name":"a\", \"admin\": true, \"x\": \"b"}', json_encode($body));
    }

    public function testOptionalMembersAndKeys(): void
    {
        $t = '{"mode": "M", "server_{prio}": {"ip": "{ip}"}, "name?": "{name}", "ref?": {"min": "{min}"}}';
        self::assertSame(
            ['mode' => 'M', 'server_2' => ['ip' => '1.2.3.4']],
            (new JsonTemplate)->render($t, ['prio' => 2, 'ip' => '1.2.3.4']),
        );
    }

    public function testEmbeddedPlaceholder(): void
    {
        self::assertSame(['url' => 'tftp://h/f'], (new JsonTemplate)->render('{"url": "tftp://{h}/{f}"}', ['h' => 'h', 'f' => 'f']));
    }

    public function testMissingMandatory(): void
    {
        $this->expectException(TemplateException::class);
        (new JsonTemplate)->render('{"id": "{id}"}', []);
    }

    public function testInvalidJson(): void
    {
        $this->expectException(TemplateException::class);
        (new JsonTemplate)->render('{"id": {id}}', ['id' => 1]);
    }
}
