<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

use PhpIpam\Ncm\Xml\XmlLoader;

/** A REST request of a module; path and body contain placeholders. */
final readonly class RequestTemplate
{
    public function __construct(
        public string $method,
        public string $path,
        public ?string $body = null,
        public string $encoding = 'json',
    ) {}

    public static function fromXml(\DOMElement $el): self
    {
        $body = XmlLoader::child($el, 'body');

        return new self(
            method: $el->getAttribute('method'),
            path: $el->getAttribute('path'),
            body: $body?->textContent,
            encoding: $el->getAttribute('encoding') ?: 'json',
        );
    }
}
