<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

/** How the REST API of this device family is reached and how a session is opened and closed. */
final readonly class RestProfile
{
    /**
     * @param list<array{when: ?string, value: string}> $apiVersions first matching wins
     */
    public function __construct(
        public array $apiVersions,
        public string $base,
        public string $authType,
        public ?RequestTemplate $login,
        public ?RequestTemplate $logout,
    ) {}
}
