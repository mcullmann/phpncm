<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Plan;

/** A fully rendered CLI line, ready to send. */
final readonly class PlannedCommand
{
    public const PHASES = ['session', 'config-enter', 'service', 'config-exit', 'save', 'logout'];

    public function __construct(
        public string $command,
        public string $phase,
        public ?string $expect = null,
        public ?string $answer = null,
        public ?int $timeout = null,
    ) {}
}
