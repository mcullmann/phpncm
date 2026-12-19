<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

/** A test case shipped inside a module: input and the expected rendered output. */
final readonly class FixtureCase
{
    /**
     * @param array<string, string> $input
     * @param list<string> $expectedCommands for protocol ssh
     * @param list<array{method: string, path: string, body: mixed}> $expectedRequests for protocol rest
     * @param list<string> $features
     */
    public function __construct(
        public string $name,
        public string $service,
        public string $protocol,
        public array $input,
        public array $expectedCommands = [],
        public array $expectedRequests = [],
        public ?string $expectedError = null,
        public ?string $firmware = null,
        public ?string $model = null,
        public array $features = [],
    ) {}
}
