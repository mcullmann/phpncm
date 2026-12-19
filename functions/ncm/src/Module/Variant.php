<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

/**
 * One implementation of a service for one protocol, valid when $when holds.
 * Either $commands (SSH) or $requests (REST) is filled.
 */
final readonly class Variant
{
    /**
     * @param array<string, array<string, string>> $maps param => (catalog value => device value)
     * @param list<Command> $commands
     * @param list<RequestTemplate> $requests
     */
    public function __construct(
        public ?string $when,
        public array $maps,
        public array $commands = [],
        public array $requests = [],
    ) {}
}
