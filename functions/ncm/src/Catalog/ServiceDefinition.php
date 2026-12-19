<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Catalog;

/**
 * A vendor independent service such as "vlan.add".
 *
 * kind "config": runs in configuration mode and the configuration is saved afterwards.
 * kind "exec":   runs in exec mode, nothing is saved (e.g. config backup).
 */
final readonly class ServiceDefinition
{
    /** @param array<string, ParameterDefinition> $parameters */
    public function __construct(
        public string $id,
        public string $label,
        public string $kind,
        public array $parameters,
        public ?string $description = null,
    ) {
        if (! in_array($kind, ['config', 'exec'], true)) {
            throw new \InvalidArgumentException("Unknown service kind '$kind' for '$id'");
        }
    }

    public function parameter(string $name): ?ParameterDefinition
    {
        return $this->parameters[$name] ?? null;
    }
}
