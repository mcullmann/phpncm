<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

/** A pattern in the device output and what to send when it appears. */
final readonly class Expect
{
    public function __construct(public string $pattern, public string $answer) {}

    public static function fromXml(\DOMElement $el): self
    {
        return new self($el->getAttribute('pattern'), self::unescape($el->getAttribute('answer')));
    }

    /** Turns the escapes \n, \r, \t and \\ of module files into real characters. */
    public static function unescape(string $s): string
    {
        return strtr($s, ['\\\\' => '\\', '\\n' => "\n", '\\r' => "\r", '\\t' => "\t"]);
    }
}
