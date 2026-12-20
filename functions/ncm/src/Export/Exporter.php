<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Export;

/**
 * Hands an identified device to another system, e.g. a monitoring server.
 * Called after "Identify device"; must be idempotent (a device may be exported again).
 */
interface Exporter
{
    /** Short name shown in the UI, e.g. "PRTG". */
    public function name(): string;

    public function export(ExportDevice $device): ExportResult;
}
