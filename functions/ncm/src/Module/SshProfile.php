<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

/** How a CLI session over SSH works on this device family. */
final readonly class SshProfile
{
    /**
     * @param list<Expect> $login
     * @param list<string> $errors
     * @param list<Command> $sessionStart
     * @param list<Command> $configEnter
     * @param list<Command> $configExit
     * @param list<Command> $save
     * @param list<Command> $logout
     */
    public function __construct(
        public string $prompt,
        public ?Expect $pager,
        public array $login,
        public array $errors,
        public array $sessionStart,
        public array $configEnter,
        public array $configExit,
        public array $save,
        public array $logout,
    ) {}
}
