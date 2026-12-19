<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

/** SNMP based identification rules of a module. Uses only standard MIB-2 values. */
final readonly class Identification
{
    /**
     * @param list<string> $sysObjectIds exact values, or prefixes ending in "."
     * @param list<string> $sysDescr regexes that must all match
     * @param array<string, string> $features flag => regex on sysDescr
     */
    public function __construct(
        public array $sysObjectIds,
        public array $sysDescr = [],
        public ?string $firmwarePattern = null,
        public ?string $modelPattern = null,
        public array $features = [],
    ) {}

    public function matches(string $sysObjectId, string $sysDescr): bool
    {
        $oid = ltrim(trim($sysObjectId), '.');
        $oid = preg_replace('/^(SNMPv2-SMI::enterprises|enterprises)\./', '1.3.6.1.4.1.', $oid) ?? $oid;
        $hit = false;
        foreach ($this->sysObjectIds as $wanted) {
            if (str_ends_with($wanted, '.') ? str_starts_with($oid.'.', $wanted) : $oid === $wanted) {
                $hit = true;
                break;
            }
        }
        if (! $hit) {
            return false;
        }
        foreach ($this->sysDescr as $pattern) {
            if (! preg_match($pattern, $sysDescr)) {
                return false;
            }
        }

        return true;
    }

    public function firmware(string $sysDescr): ?string
    {
        return self::capture($this->firmwarePattern, $sysDescr);
    }

    public function model(string $sysDescr): ?string
    {
        return self::capture($this->modelPattern, $sysDescr);
    }

    /** @return list<string> */
    public function features(string $sysDescr): array
    {
        $found = [];
        foreach ($this->features as $name => $pattern) {
            if (preg_match($pattern, $sysDescr)) {
                $found[] = $name;
            }
        }

        return $found;
    }

    private static function capture(?string $pattern, string $subject): ?string
    {
        if ($pattern === null || ! preg_match($pattern, $subject, $m)) {
            return null;
        }

        return $m[1] ?? $m[0];
    }
}
