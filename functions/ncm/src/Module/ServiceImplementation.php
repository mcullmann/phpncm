<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

use PhpIpam\Ncm\Catalog\ParameterDefinition;

/** How one module implements one catalog service. */
final readonly class ServiceImplementation
{
    /**
     * @param array<string, ParameterDefinition> $extraParameters device specific parameters
     * @param list<Variant> $ssh
     * @param list<Variant> $rest
     */
    public function __construct(
        public string $serviceId,
        public array $extraParameters,
        public array $ssh,
        public array $rest,
    ) {}
}
