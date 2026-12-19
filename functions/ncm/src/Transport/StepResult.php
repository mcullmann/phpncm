<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

/** Result of one command or request. */
final readonly class StepResult
{
    public function __construct(
        public string $step,
        public string $phase,
        public bool $ok,
        public string $output = '',
        public ?string $error = null,
    ) {}
}
