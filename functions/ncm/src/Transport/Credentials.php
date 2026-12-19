<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

/** Where and how to log in. Never logged; the password is redacted from transcripts. */
final readonly class Credentials
{
    public function __construct(
        public string $host,
        public string $username,
        #[\SensitiveParameter] public string $password,
        public ?int $port = null,
        public bool $verifyTls = true,
        public int $connectTimeout = 10,
    ) {}

    public function __debugInfo(): array
    {
        return ['host' => $this->host, 'username' => $this->username, 'password' => '******', 'port' => $this->port, 'verifyTls' => $this->verifyTls];
    }
}
