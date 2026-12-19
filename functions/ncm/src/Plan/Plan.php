<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Plan;

use PhpIpam\Ncm\DeviceContext;
use PhpIpam\Ncm\Module\RestProfile;
use PhpIpam\Ncm\Module\SshProfile;

/**
 * Everything that will be sent to one device for one service call.
 * Built by the Engine without any network access; used for the preview,
 * for fixtures and by the transports.
 */
final readonly class Plan
{
    /**
     * @param list<PlannedCommand> $commands protocol ssh
     * @param list<PlannedRequest> $requests protocol rest
     */
    public function __construct(
        public DeviceContext $device,
        public string $serviceId,
        public string $protocol,
        public array $commands = [],
        public array $requests = [],
        public ?SshProfile $ssh = null,
        public ?RestProfile $rest = null,
        public ?string $apiBase = null,
    ) {}

    /** @return list<string> only the lines that implement the service itself */
    public function serviceCommands(): array
    {
        return array_values(array_map(
            static fn (PlannedCommand $c) => $c->command,
            array_filter($this->commands, static fn (PlannedCommand $c) => $c->phase === 'service'),
        ));
    }

    /** Human readable preview, credentials are never part of a plan. */
    public function toText(): string
    {
        $lines = [];
        if ($this->protocol === 'ssh') {
            foreach ($this->commands as $c) {
                $line = $c->command;
                if ($c->expect !== null) {
                    $line .= '    # on "'.$c->expect.'" answer "'.addcslashes((string) $c->answer, "\r\n\t").'"';
                }
                $lines[] = $line;
            }
        } else {
            if ($this->rest?->login) {
                $lines[] = $this->rest->login->method.' '.$this->apiBase.$this->rest->login->path.'    # login';
            }
            foreach ($this->requests as $r) {
                $lines[] = $r->method.' '.$this->apiBase.$r->path;
                $body = $r->encodedBody();
                if ($body !== null) {
                    $lines[] = '  '.$body;
                }
            }
            if ($this->rest?->logout) {
                $lines[] = $this->rest->logout->method.' '.$this->apiBase.$this->rest->logout->path.'    # logout';
            }
        }

        return implode("\n", $lines);
    }
}
