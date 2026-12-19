<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Transport;

final readonly class HttpResponse
{
    /** @param array<string, list<string>> $headers lower-case names */
    public function __construct(public int $status, public array $headers, public string $body) {}

    /** @return list<string> */
    public function header(string $name): array
    {
        return $this->headers[strtolower($name)] ?? [];
    }
}
