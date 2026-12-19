<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Condition;

/**
 * A firmware version split into an optional alphabetic prefix and numeric parts.
 *
 *   "KB.16.10.0010" -> prefix KB, [16, 10, 10]   (AOS-S)
 *   "FL.10.13.1000" -> prefix FL, [10, 13, 1000] (AOS-CX)
 *   "16.08"         -> no prefix, [16, 8]
 *   "17.9.4a"       -> no prefix, [17, 9, 4]     (letters after a number are ignored)
 *
 * Missing trailing parts count as 0, so "16.10" equals "16.10.0000".
 */
final readonly class Version
{
    /** @param list<int> $parts */
    public function __construct(public ?string $prefix, public array $parts, public string $raw) {}

    public static function parse(string $raw): self
    {
        $raw = trim($raw);
        $prefix = null;
        $tokens = preg_split('/[.\-_ ]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($tokens !== [] && preg_match('/^[A-Za-z]+$/', $tokens[0])) {
            $prefix = strtoupper(array_shift($tokens));
        }
        $parts = [];
        foreach ($tokens as $t) {
            if (! preg_match('/^(\d+)/', $t, $m)) {
                break;
            }
            $parts[] = (int) $m[1];
        }
        if ($parts === []) {
            throw new \InvalidArgumentException("Not a version: '$raw'");
        }

        return new self($prefix, $parts, $raw);
    }

    /** @return int -1, 0 or 1; the prefix is not compared */
    public function compare(self $other): int
    {
        $n = max(count($this->parts), count($other->parts));
        for ($i = 0; $i < $n; $i++) {
            $c = ($this->parts[$i] ?? 0) <=> ($other->parts[$i] ?? 0);
            if ($c !== 0) {
                return $c;
            }
        }

        return 0;
    }
}
