<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Export;

final readonly class ExportResult
{
    public const CREATED = 'created';

    public const EXISTS = 'exists';

    public const SKIPPED = 'skipped';

    public const FAILED = 'failed';

    public function __construct(public string $status, public string $message = '') {}

    public function ok(): bool
    {
        return $this->status !== self::FAILED;
    }
}
