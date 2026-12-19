<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Plan;

/** A fully rendered REST request (path relative to the API base). */
final readonly class PlannedRequest
{
    /** @param array<mixed>|null $body */
    public function __construct(
        public string $method,
        public string $path,
        public ?array $body = null,
        public string $encoding = 'json',
    ) {}

    public function encodedBody(): ?string
    {
        if ($this->body === null) {
            return null;
        }

        return $this->encoding === 'form'
            ? http_build_query($this->body)
            : json_encode($this->body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
