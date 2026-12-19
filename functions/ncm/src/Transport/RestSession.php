<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

use PhpIpam\Ncm\Module\RequestTemplate;
use PhpIpam\Ncm\Plan\Plan;
use PhpIpam\Ncm\Plan\PlannedRequest;
use PhpIpam\Ncm\Template\JsonTemplate;
use PhpIpam\Ncm\Template\TemplateRenderer;

/**
 * Runs the REST part of a Plan: login, requests, logout.
 * Logout is always attempted, because devices like AOS-S only allow a few sessions.
 * The first HTTP error (status >= 400) stops the run.
 */
final class RestSession
{
    /** @var array<string, string> */
    private array $cookies = [];

    public function __construct(
        private readonly HttpClient $http,
        private readonly Credentials $credentials,
        private readonly Transcript $transcript,
    ) {
        $this->transcript->addSecret($credentials->password);
    }

    public function run(Plan $plan): RunResult
    {
        $profile = $plan->rest ?? throw new TransportException('Plan has no REST profile');
        $port = $this->credentials->port !== null ? ':'.$this->credentials->port : '';
        $host = str_contains($this->credentials->host, ':') && ! str_starts_with($this->credentials->host, '[')
            ? '['.$this->credentials->host.']'
            : $this->credentials->host;
        $baseUrl = 'https://'.$host.$port.$plan->apiBase;

        foreach ($plan->requests as $r) {
            $this->transcript->add(Transcript::RENDERED, $r->method.' '.$plan->apiBase.$r->path.($r->body !== null ? ' '.$r->encodedBody() : ''));
        }

        $steps = [];
        $error = null;
        $loggedIn = false;
        try {
            if ($profile->login !== null) {
                $resp = $this->send($baseUrl, $this->authRequest($profile->login), $profile->authType);
                $ok = $resp->status < 400;
                $steps[] = new StepResult('login', 'session', $ok, '', $ok ? null : "HTTP {$resp->status}");
                if (! $ok) {
                    throw new TransportException("REST login failed with HTTP {$resp->status}");
                }
                $loggedIn = true;
            }
            foreach ($plan->requests as $r) {
                if ($error !== null) {
                    $steps[] = new StepResult($r->method.' '.$r->path, 'service', false, '', 'skipped after an earlier error');

                    continue;
                }
                $resp = $this->send($baseUrl, $r, $profile->authType);
                $ok = $resp->status < 400;
                $steps[] = new StepResult($r->method.' '.$r->path, 'service', $ok, $resp->body, $ok ? null : "HTTP {$resp->status}: ".$this->shorten($resp->body));
                if (! $ok) {
                    $error = "Device rejected {$r->method} {$r->path}: HTTP {$resp->status}";
                    $this->transcript->add(Transcript::ERROR, $error);
                }
            }
        } catch (TransportException $e) {
            $error ??= $e->getMessage();
            $this->transcript->add(Transcript::ERROR, $e->getMessage());
        } finally {
            if ($loggedIn && $profile->logout !== null) {
                try {
                    $resp = $this->send($baseUrl, $this->authRequest($profile->logout), $profile->authType);
                    $steps[] = new StepResult('logout', 'logout', $resp->status < 400, '', $resp->status < 400 ? null : "HTTP {$resp->status}");
                } catch (TransportException $e) {
                    $steps[] = new StepResult('logout', 'logout', false, '', $e->getMessage());
                    $this->transcript->add(Transcript::ERROR, 'Logout failed: '.$e->getMessage());
                }
            }
        }

        return new RunResult($error === null, $steps, $this->transcript, $error, $error === null);
    }

    private function authRequest(RequestTemplate $t): PlannedRequest
    {
        $values = ['username' => $this->credentials->username, 'password' => $this->credentials->password];

        return new PlannedRequest(
            method: $t->method,
            path: (new TemplateRenderer)->render($t->path, array_map('rawurlencode', $values)),
            body: $t->body === null ? null : (new JsonTemplate)->render($t->body, $values),
            encoding: $t->encoding,
        );
    }

    private function send(string $baseUrl, PlannedRequest $r, string $authType): HttpResponse
    {
        $headers = ['Accept' => 'application/json'];
        $body = $r->encodedBody();
        if ($body !== null) {
            $headers['Content-Type'] = $r->encoding === 'form' ? 'application/x-www-form-urlencoded' : 'application/json';
        }
        if ($authType === 'basic') {
            $headers['Authorization'] = 'Basic '.base64_encode($this->credentials->username.':'.$this->credentials->password);
        }
        if ($this->cookies !== []) {
            $headers['Cookie'] = implode('; ', array_map(static fn ($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies));
        }

        $this->transcript->add(Transcript::SENT, $r->method.' '.$baseUrl.$r->path.($body !== null ? "\n".$body : ''));
        $resp = $this->http->request($r->method, $baseUrl.$r->path, $headers, $body);
        foreach ($resp->header('set-cookie') as $cookie) {
            [$pair] = explode(';', $cookie, 2);
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $name = trim($name);
            if ($name !== '') {
                $this->cookies[$name] = trim($value);
                $this->transcript->addSecret(trim($value));
            }
        }
        // AOS-S returns the session cookie in the JSON body of the login
        $json = json_decode($resp->body, true);
        if (is_array($json) && isset($json['cookie']) && is_string($json['cookie']) && str_contains($json['cookie'], '=')) {
            [$name, $value] = explode('=', $json['cookie'], 2);
            $this->cookies[trim($name)] = trim($value);
            $this->transcript->addSecret(trim($value));
        }
        $this->transcript->add(Transcript::RECEIVED, "HTTP {$resp->status}\n".$this->shorten($resp->body, 4000));

        return $resp;
    }

    private function shorten(string $s, int $max = 300): string
    {
        return strlen($s) > $max ? substr($s, 0, $max).'…' : $s;
    }
}
