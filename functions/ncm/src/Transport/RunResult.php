<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

/** Outcome of running one Plan on one device. */
final readonly class RunResult
{
    /** @param list<StepResult> $steps */
    public function __construct(
        public bool $ok,
        public array $steps,
        public Transcript $transcript,
        public ?string $error = null,
        public bool $saved = false,
    ) {}

    /** Output of the service steps, e.g. a "show" or backup result. */
    public function serviceOutput(): string
    {
        return implode("\n", array_map(
            static fn (StepResult $s) => $s->output,
            array_filter($this->steps, static fn (StepResult $s) => $s->phase === 'service'),
        ));
    }
}
