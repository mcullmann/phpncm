<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Export;

/** What an exporter gets to know about a device. No credentials. */
final readonly class ExportDevice
{
    public function __construct(
        public string $hostname,
        public string $ip,
        public string $moduleId,
        public ?string $model = null,
        public ?string $firmware = null,
        public ?string $description = null,
    ) {}
}
