<?php

declare(strict_types=1);

namespace PhpIpam\Ncm;

/**
 * What the engine knows about one device when it builds a plan.
 * Firmware should be read live from the device before a run.
 */
final readonly class DeviceContext
{
    /**
     * @param list<string> $features free-form flags used in conditions, e.g. "poe", "stacked"
     */
    public function __construct(
        public string $moduleId,
        public ?string $firmware = null,
        public ?string $model = null,
        public array $features = [],
        public ?string $hostname = null,
    ) {}
}
