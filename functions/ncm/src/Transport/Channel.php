<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

/** A raw interactive byte stream to a device CLI (an SSH shell, or a replay in tests). */
interface Channel
{
    public function send(string $data): void;

    /**
     * Waits up to $timeout seconds for data.
     *
     * @return string|null received bytes ('' on timeout), null when the channel is closed
     */
    public function receive(float $timeout): ?string;

    public function close(): void;
}
