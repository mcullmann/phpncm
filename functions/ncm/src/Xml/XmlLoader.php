<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Xml;

use PhpIpam\Ncm\NcmException;

/**
 * Loads an XML file safely (no network, no external entities) and validates it against an XSD.
 */
final class XmlLoader
{
    public static function load(string $file, ?string $xsd = null): \DOMDocument
    {
        if (! is_file($file) || ! is_readable($file)) {
            throw new NcmException("File not readable: $file");
        }

        return self::loadString((string) file_get_contents($file), $xsd, $file);
    }

    public static function loadString(string $xml, ?string $xsd = null, string $source = 'string'): \DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $doc = new \DOMDocument;
            $doc->preserveWhiteSpace = false;
            if (! $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS)) {
                throw new NcmException("$source: not well-formed XML. ".self::errors());
            }
            if ($doc->doctype !== null) {
                throw new NcmException("$source: DOCTYPE is not allowed");
            }
            if ($xsd !== null && ! $doc->schemaValidate($xsd)) {
                throw new NcmException("$source: does not match ".basename($xsd).'. '.self::errors());
            }

            return $doc;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** @return list<\DOMElement> direct child elements with the given local name */
    public static function children(\DOMElement $parent, string $name): array
    {
        $result = [];
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->localName === $name) {
                $result[] = $node;
            }
        }

        return $result;
    }

    public static function child(\DOMElement $parent, string $name): ?\DOMElement
    {
        return self::children($parent, $name)[0] ?? null;
    }

    private static function errors(): string
    {
        $messages = [];
        foreach (libxml_get_errors() as $error) {
            $messages[] = sprintf('Line %d: %s', $error->line, trim($error->message));
        }

        return implode(' | ', array_slice($messages, 0, 5));
    }
}
