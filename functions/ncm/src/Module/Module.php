<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

/** A loaded and validated device module. */
final readonly class Module
{
    /**
     * @param array<string, ServiceImplementation> $services
     * @param list<FixtureCase> $tests
     * @param list<array{model: ?string, firmware: ?string, protocol: ?string, note: string}> $tested
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $vendor,
        public string $platform,
        public Identification $identification,
        public ?SshProfile $ssh,
        public ?RestProfile $rest,
        public array $services,
        public array $tests = [],
        public array $tested = [],
        public ?string $file = null,
    ) {}

    public function service(string $id): ?ServiceImplementation
    {
        return $this->services[$id] ?? null;
    }

    /** @return list<string> */
    public function protocols(): array
    {
        return array_values(array_filter(['ssh' => $this->ssh !== null ? 'ssh' : null, 'rest' => $this->rest !== null ? 'rest' : null]));
    }
}
