<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

/**
 * A fake device for tests and for replaying recorded sessions: answers each
 * expected input with canned output. Unexpected input fails loudly.
 */
final class ScriptedChannel implements Channel
{
    private string $pending;

    /** @var list<string> */
    public array $sent = [];

    private bool $closed = false;

    /**
     * @param string $banner output right after connecting (ending with the first prompt)
     * @param list<array{0: string, 1: string|null}> $script pairs of (exact input, output); output null closes the channel
     */
    public function __construct(string $banner, private array $script)
    {
        $this->pending = $banner;
    }

    public function send(string $data): void
    {
        $this->sent[] = $data;
        $next = array_shift($this->script);
        if ($next === null) {
            throw new TransportException('Scripted device got unexpected input '.json_encode($data));
        }
        if ($next[0] !== $data) {
            throw new TransportException('Scripted device expected '.json_encode($next[0]).', got '.json_encode($data));
        }
        if ($next[1] === null) {
            $this->closed = true;
        } else {
            $this->pending .= $next[1];
        }
    }

    public function receive(float $timeout): ?string
    {
        if ($this->pending !== '') {
            // hand out data in small pieces, like a real network does
            $chunk = substr($this->pending, 0, 17);
            $this->pending = (string) substr($this->pending, 17);

            return $chunk;
        }

        return $this->closed ? null : '';
    }

    public function close(): void
    {
        $this->closed = true;
    }

    public function done(): bool
    {
        return $this->script === [];
    }
}
