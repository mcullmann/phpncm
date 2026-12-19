<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

use phpseclib3\Net\SSH2;

/** Interactive SSH shell using phpseclib 3. */
final class SshChannel implements Channel
{
    private SSH2 $ssh;

    public function __construct(Credentials $credentials)
    {
        $this->ssh = new SSH2($credentials->host, $credentials->port ?? 22, $credentials->connectTimeout);
        // network devices print their own prompts; a dumb terminal avoids most escape sequences
        $this->ssh->setTerminal('dumb');
        $this->ssh->setWindowSize(200, 50);
        if (! $this->ssh->login($credentials->username, $credentials->password)) {
            throw new TransportException("SSH login to {$credentials->host} failed");
        }
        if (! $this->ssh->openShell()) {
            throw new TransportException("Could not open a shell on {$credentials->host}");
        }
    }

    public function hostKeyFingerprint(): ?string
    {
        $key = $this->ssh->getServerPublicHostKey();

        return $key === false ? null : 'SHA256:'.base64_encode(hash('sha256', (string) base64_decode(explode(' ', $key)[1] ?? '', true), true));
    }

    public function send(string $data): void
    {
        if (! $this->ssh->isShellOpen()) {
            throw new TransportException('The device closed the session');
        }
        $this->ssh->write($data);
    }

    public function receive(float $timeout): ?string
    {
        // phpseclib would silently open a new shell when reading from a closed one
        if (! $this->ssh->isConnected() || ! $this->ssh->isShellOpen()) {
            return null;
        }
        $this->ssh->setTimeout($timeout);
        $data = $this->ssh->read('', SSH2::READ_NEXT);
        if ($data === false || $data === true) {
            return $this->ssh->isConnected() ? '' : null;
        }

        return $data;
    }

    public function close(): void
    {
        $this->ssh->disconnect();
    }
}
