<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

use PhpIpam\Ncm\Module\SshProfile;
use PhpIpam\Ncm\Plan\Plan;
use PhpIpam\Ncm\Plan\PlannedCommand;

/**
 * Runs the CLI part of a Plan over a Channel. Vendor independent: all device
 * specifics (prompt, pager, login questions, error strings) come from the module.
 *
 * Error policy: the first rejected command stops the run. The configuration is
 * then NOT saved; the session still leaves configuration mode and logs out.
 */
final class CliSession
{
    /** Strips VT100/ANSI sequences that e.g. AOS-S prints even on dumb terminals. */
    private const ANSI = '/\e(\[[0-9;?]*[ -\/]*[@-~]|[()][0-9A-Za-z]|[78=>DEHMc]|\][^\a\e]*(\a|\e\\\\))/';

    private string $carry = '';

    public function __construct(
        private readonly Channel $channel,
        private readonly Transcript $transcript,
        private readonly float $defaultTimeout = 15.0,
    ) {}

    public function run(Plan $plan): RunResult
    {
        $profile = $plan->ssh ?? throw new TransportException('Plan has no SSH profile');
        foreach ($plan->commands as $c) {
            $this->transcript->add(Transcript::RENDERED, '['.$c->phase.'] '.$c->command);
        }

        $steps = [];
        $error = null;
        $saved = false;
        try {
            $this->readUntilPrompt($profile, $this->defaultTimeout, null, true);
            $failed = false;
            foreach ($plan->commands as $c) {
                if ($failed && in_array($c->phase, ['service', 'save'], true)) {
                    $steps[] = new StepResult($c->command, $c->phase, false, '', 'skipped after an earlier error');

                    continue;
                }
                if ($c->phase === 'logout') {
                    $this->logout($profile, $c);
                    $steps[] = new StepResult($c->command, $c->phase, true);

                    continue;
                }
                $step = $this->execute($profile, $c);
                $steps[] = $step;
                if (! $step->ok && ! $failed) {
                    $failed = true;
                    $error = "Device rejected '{$c->command}': {$step->error}";
                    $this->transcript->add(Transcript::ERROR, $error);
                }
                if ($step->ok && $c->phase === 'save') {
                    $saved = true;
                }
            }
        } catch (TransportException $e) {
            $error ??= $e->getMessage();
            $this->transcript->add(Transcript::ERROR, $e->getMessage());
        } finally {
            $this->channel->close();
        }

        return new RunResult($error === null, $steps, $this->transcript, $error, $saved);
    }

    private function execute(SshProfile $profile, PlannedCommand $c): StepResult
    {
        $this->sendLine($c->command);
        $output = $this->readUntilPrompt($profile, (float) ($c->timeout ?? $this->defaultTimeout), $c);
        $body = $this->stripEcho($output, $c->command);
        foreach ($profile->errors as $pattern) {
            if (preg_match($pattern, $body, $m)) {
                return new StepResult($c->command, $c->phase, false, $body, trim($this->lineOf($body, $m[0])));
            }
        }

        return new StepResult($c->command, $c->phase, true, $body);
    }

    private function logout(SshProfile $profile, PlannedCommand $c): void
    {
        $this->sendLine($c->command);
        // the device usually closes the channel; a missing prompt is fine here
        try {
            $this->readUntilPrompt($profile, min(5.0, $this->defaultTimeout), $c, false, true);
        } catch (TransportException) {
        }
    }

    private function sendLine(string $line): void
    {
        $this->transcript->add(Transcript::SENT, $line."\n");
        $this->channel->send($line."\n");
    }

    private function send(string $data): void
    {
        $this->transcript->add(Transcript::SENT, $data);
        $this->channel->send($data);
    }

    /**
     * Reads until the last line of output matches the prompt pattern.
     * Answers the pager, login questions (at login) and the command's own question.
     */
    private function readUntilPrompt(SshProfile $profile, float $timeout, ?PlannedCommand $c, bool $login = false, bool $closeOk = false): string
    {
        $buffer = '';
        $output = '';
        $answeredCommand = false;
        $answeredLogin = [];
        $deadline = microtime(true) + $timeout;
        while (true) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                throw new TransportException(sprintf('Timeout after %.0f s waiting for the prompt%s', $timeout, $c ? " after '{$c->command}'" : ' after login'));
            }
            $chunk = $this->channel->receive(min(0.5, $remaining));
            if ($chunk === null) {
                if ($closeOk) {
                    return str_replace("\r", '', $output.$buffer);
                }
                throw new TransportException('Connection closed by the device'.($c ? " after '{$c->command}'" : ''));
            }
            if ($chunk === '') {
                continue;
            }
            $this->transcript->add(Transcript::RECEIVED, $chunk);
            // keep a trailing CR or an unfinished escape sequence for the next chunk
            $chunk = $this->carry.$chunk;
            $this->carry = '';
            if (preg_match('/(\r+|\e[^A-Za-z]*)\z/', $chunk, $m)) {
                $this->carry = $m[1];
                $chunk = substr($chunk, 0, -strlen($m[1]));
            }
            $buffer .= $this->clean($chunk);
            // a bare CR returns to the line start (pagers erase their line this way)
            $buffer = (string) preg_replace('/[^\n]*\r(?!\n|$)/', '', $buffer);

            if ($profile->pager !== null && preg_match($profile->pager->pattern, $buffer, $m, PREG_OFFSET_CAPTURE)) {
                $buffer = substr($buffer, 0, $m[0][1]);
                $this->send($profile->pager->answer);
                $deadline = microtime(true) + $timeout;

                continue;
            }
            if ($login) {
                foreach ($profile->login as $i => $expect) {
                    if (! isset($answeredLogin[$i]) && preg_match($expect->pattern, $buffer)) {
                        $answeredLogin[$i] = true;
                        $output .= $buffer;
                        $buffer = '';
                        $this->send($expect->answer);

                        continue 2;
                    }
                }
            }
            if ($c !== null && $c->expect !== null && ! $answeredCommand && preg_match($c->expect, $buffer)) {
                $answeredCommand = true;
                $output .= $buffer;
                $buffer = '';
                $this->send((string) $c->answer);

                continue;
            }

            $lastLine = substr($buffer, (int) strrpos("\n".$buffer, "\n"));
            if (preg_match($profile->prompt, rtrim($lastLine, "\r"))) {
                $output .= substr($buffer, 0, strlen($buffer) - strlen($lastLine));

                return str_replace("\r", '', $output);
            }
        }
    }

    private function clean(string $s): string
    {
        $s = (string) preg_replace(self::ANSI, '', $s);
        // PTYs turn "\r\n" into "\r\r\n"
        $s = (string) preg_replace('/\r+\n/', "\n", $s);

        return str_replace(["\x07", "\x08"], '', $s);
    }

    private function stripEcho(string $output, string $command): string
    {
        $lines = explode("\n", $output);
        if ($lines !== [] && str_contains($lines[0], $command)) {
            array_shift($lines);
        }

        return trim(implode("\n", $lines));
    }

    private function lineOf(string $text, string $match): string
    {
        foreach (explode("\n", $text) as $line) {
            if (str_contains($line, trim($match))) {
                return $line;
            }
        }

        return $match;
    }
}
