<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

/** One CLI line of a module: a template plus an optional interactive question/answer. */
final readonly class Command
{
    public function __construct(
        public string $template,
        public ?string $expect = null,
        public ?string $answer = null,
        public ?int $timeout = null,
    ) {}

    public static function fromXml(\DOMElement $el): self
    {
        return new self(
            template: $el->textContent,
            expect: $el->hasAttribute('expect') ? $el->getAttribute('expect') : null,
            answer: $el->hasAttribute('answer') ? Expect::unescape($el->getAttribute('answer')) : null,
            timeout: $el->hasAttribute('timeout') ? (int) $el->getAttribute('timeout') : null,
        );
    }
}
