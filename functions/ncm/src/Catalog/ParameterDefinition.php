<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Catalog;

/**
 * One typed parameter of a service.
 *
 * Supported types:
 *  int, bool, ipv4, ipv6, ip, hostname, host (ip or hostname),
 *  name (letters, digits, "_", "-", "."), text (printable, no quotes),
 *  filename, enum (one of $values), list (several values of type $itemType).
 */
final readonly class ParameterDefinition
{
    public const TYPES = ['int', 'bool', 'ipv4', 'ipv6', 'ip', 'hostname', 'host', 'name', 'text', 'filename', 'enum', 'list'];

    /**
     * @param list<string> $values allowed values for enum
     */
    public function __construct(
        public string $name,
        public string $type,
        public bool $required = false,
        public ?string $label = null,
        public ?int $min = null,
        public ?int $max = null,
        public ?int $maxLength = null,
        public array $values = [],
        public ?string $itemType = null,
        public ?int $maxItems = null,
        public ?string $default = null,
        public ?string $description = null,
    ) {
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Unknown parameter type '$type' for '$name'");
        }
        if ($type === 'list' && ($itemType === null || $itemType === 'list' || ! in_array($itemType, self::TYPES, true))) {
            throw new \InvalidArgumentException("List parameter '$name' needs a valid item type");
        }
        if ($type === 'enum' && $values === []) {
            throw new \InvalidArgumentException("Enum parameter '$name' needs values");
        }
    }

    public static function fromXml(\DOMElement $el): self
    {
        $int = static fn (string $attr): ?int => $el->hasAttribute($attr) ? (int) $el->getAttribute($attr) : null;
        $str = static fn (string $attr): ?string => $el->hasAttribute($attr) ? $el->getAttribute($attr) : null;
        $type = $el->getAttribute('type');
        $values = $str('values');

        return new self(
            name: $el->getAttribute('name'),
            type: $type,
            required: $el->getAttribute('required') === 'true',
            label: $str('label'),
            min: $int('min'),
            max: $int('max'),
            maxLength: $int('maxlength'),
            values: $values === null ? [] : array_values(array_filter(array_map('trim', explode(',', $values)), 'strlen')),
            itemType: $str('of'),
            maxItems: $int('maxitems'),
            default: $str('default'),
            description: $str('description'),
        );
    }

    /** @return array<string, mixed> plain array, e.g. for building a form */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), static fn ($v) => $v !== null && $v !== []);
    }
}
