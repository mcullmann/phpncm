<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

/**
 * Debug log of one run: what was rendered, what was sent and what came back.
 * Comparing these three shows whether a problem is in the module (wrong command)
 * or in the transport (command arrives differently). Secrets are redacted on write.
 */
final class Transcript
{
    public const RENDERED = 'rendered';

    public const SENT = 'sent';

    public const RECEIVED = 'received';

    public const INFO = 'info';

    public const ERROR = 'error';

    /** @var list<array{t: float, type: string, text: string}> */
    private array $entries = [];

    /** @var list<string> */
    private array $secrets = [];

    private readonly float $start;

    public function __construct()
    {
        $this->start = microtime(true);
    }

    public function addSecret(#[\SensitiveParameter] string $secret): void
    {
        if ($secret !== '' && ! in_array($secret, $this->secrets, true)) {
            $this->secrets[] = $secret;
            // also hide JSON- and URL-encoded forms
            $this->secrets[] = substr((string) json_encode($secret), 1, -1);
            $this->secrets[] = rawurlencode($secret);
            $this->secrets[] = urlencode($secret);
            $this->secrets = array_values(array_unique(array_filter($this->secrets, 'strlen')));
            usort($this->secrets, static fn ($a, $b) => strlen($b) <=> strlen($a));
        }
    }

    public function add(string $type, string $text): void
    {
        $this->entries[] = ['t' => round(microtime(true) - $this->start, 3), 'type' => $type, 'text' => $this->redact($text)];
    }

    public function redact(string $text): string
    {
        foreach ($this->secrets as $s) {
            $text = str_replace($s, '******', $text);
        }

        return $text;
    }

    /** @return list<array{t: float, type: string, text: string}> */
    public function entries(): array
    {
        return $this->entries;
    }

    public function toText(): string
    {
        $out = [];
        foreach ($this->entries as $e) {
            $prefix = sprintf('[%8.3f] %-8s ', $e['t'], $e['type']);
            // sent data is shown byte exact (\n visible), received data keeps its line breaks
            $text = match ($e['type']) {
                self::SENT => addcslashes($e['text'], "\0..\37\177"),
                self::RECEIVED => addcslashes($e['text'], "\0..\11\13..\37\177"),
                default => $e['text'],
            };
            $out[] = $prefix.str_replace("\n", "\n".str_repeat(' ', strlen($prefix)), rtrim($text, "\n"));
        }

        return implode("\n", $out)."\n";
    }

    public function toJson(): string
    {
        return json_encode($this->entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '[]';
    }
}
