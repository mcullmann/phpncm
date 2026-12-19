<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

use PhpIpam\Ncm\Plan\Plan;

/** Connects to a device and runs a Plan with the matching session type. */
final class Runner
{
    /** @var \Closure(Credentials): Channel */
    private \Closure $channelFactory;

    /** @var \Closure(Credentials): HttpClient */
    private \Closure $httpFactory;

    public function __construct(?\Closure $channelFactory = null, ?\Closure $httpFactory = null)
    {
        $this->channelFactory = $channelFactory ?? static fn (Credentials $c): Channel => new SshChannel($c);
        $this->httpFactory = $httpFactory ?? static fn (Credentials $c): HttpClient => new CurlHttpClient($c->verifyTls);
    }

    public function run(Plan $plan, Credentials $credentials): RunResult
    {
        $transcript = new Transcript;
        $transcript->addSecret($credentials->password);
        $transcript->add(Transcript::INFO, sprintf('%s %s on %s (module %s, firmware %s)', strtoupper($plan->protocol), $plan->serviceId, $credentials->host, $plan->device->moduleId, $plan->device->firmware ?? 'unknown'));

        try {
            if ($plan->protocol === 'ssh') {
                $channel = ($this->channelFactory)($credentials);

                return (new CliSession($channel, $transcript))->run($plan);
            }
            if (! $credentials->verifyTls) {
                $transcript->add(Transcript::INFO, 'TLS certificate check is switched off for this device');
            }

            return (new RestSession(($this->httpFactory)($credentials), $credentials, $transcript))->run($plan);
        } catch (TransportException|\RuntimeException $e) {
            $message = $transcript->redact($e->getMessage());
            $transcript->add(Transcript::ERROR, $message);

            return new RunResult(false, [], $transcript, $message);
        }
    }
}
