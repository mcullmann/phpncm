<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Condition;

use PhpIpam\Ncm\DeviceContext;
use PhpIpam\Ncm\NcmException;

/**
 * Evaluates "when" conditions of module variants.
 *
 * Grammar:
 *   expr    := and ( "or" and )*
 *   and     := unary ( "and" unary )*
 *   unary   := "not" unary | "(" expr ")" | test
 *   test    := "version" OP VERSION
 *            | "prefix" ("==" | "!=") WORD      firmware prefix, e.g. KB
 *            | "model" ("==" | "!=") WORD       product number, e.g. J9850A
 *            | "feature" WORD                  device flag, e.g. poe
 *   OP      := "==" | "!=" | "<" | "<=" | ">" | ">="
 *
 * Example: version >= 16.08 and not feature stacked
 *
 * A test on an unknown firmware or model is false (and its negation true),
 * so a module should always provide a variant without condition as fallback.
 */
final class ConditionEvaluator
{
    /** @var list<string> */
    private array $tokens = [];

    private int $pos = 0;

    private DeviceContext $device;

    public function evaluate(?string $condition, DeviceContext $device): bool
    {
        if ($condition === null || trim($condition) === '') {
            return true;
        }
        $this->tokens = $this->tokenize($condition);
        $this->pos = 0;
        $this->device = $device;
        $result = $this->expr();
        if ($this->pos < count($this->tokens)) {
            throw new NcmException("Unexpected '{$this->tokens[$this->pos]}' in condition: $condition");
        }

        return $result;
    }

    /** Checks the syntax without a device; throws on errors. */
    public function check(string $condition): void
    {
        $this->evaluate($condition, new DeviceContext('check', '0', 'check'));
    }

    /** @return list<string> */
    private function tokenize(string $s): array
    {
        preg_match_all('/\s*(\(|\)|==|!=|<=|>=|<|>|[A-Za-z0-9_.\-]+|\S)/', $s, $m);

        return $m[1];
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->pos] ?? null;
    }

    private function next(): string
    {
        return $this->tokens[$this->pos++] ?? throw new NcmException('Unexpected end of condition');
    }

    private function expr(): bool
    {
        $v = $this->and();
        while ($this->peek() === 'or') {
            $this->pos++;
            $r = $this->and();
            $v = $v || $r;
        }

        return $v;
    }

    private function and(): bool
    {
        $v = $this->unary();
        while ($this->peek() === 'and') {
            $this->pos++;
            $r = $this->unary();
            $v = $v && $r;
        }

        return $v;
    }

    private function unary(): bool
    {
        $t = $this->next();
        if ($t === 'not') {
            return ! $this->unary();
        }
        if ($t === '(') {
            $v = $this->expr();
            if ($this->next() !== ')') {
                throw new NcmException("Missing ')' in condition");
            }

            return $v;
        }

        return match ($t) {
            'version' => $this->version(),
            'prefix' => $this->equals(strtoupper((string) $this->firmware()?->prefix)),
            'model' => $this->equals((string) $this->device->model),
            'feature' => in_array($this->word(), $this->device->features, true),
            default => throw new NcmException("Unknown test '$t' in condition"),
        };
    }

    private function version(): bool
    {
        $op = $this->next();
        $wanted = Version::parse($this->word());
        $actual = $this->firmware();
        if ($actual === null) {
            return false;
        }
        $c = $actual->compare($wanted);

        return match ($op) {
            '==' => $c === 0,
            '!=' => $c !== 0,
            '<' => $c < 0,
            '<=' => $c <= 0,
            '>' => $c > 0,
            '>=' => $c >= 0,
            default => throw new NcmException("Unknown operator '$op' in condition"),
        };
    }

    private function equals(string $actual): bool
    {
        $op = $this->next();
        $wanted = $this->word();
        $eq = $actual !== '' && strcasecmp($actual, $wanted) === 0;

        return match ($op) {
            '==' => $eq,
            '!=' => ! $eq,
            default => throw new NcmException("Operator '$op' not allowed here, use == or !="),
        };
    }

    private function word(): string
    {
        $w = $this->next();
        if (! preg_match('/^[A-Za-z0-9_.\-]+$/', $w) || in_array($w, ['and', 'or', 'not'], true)) {
            throw new NcmException("Expected a value, got '$w' in condition");
        }

        return $w;
    }

    private function firmware(): ?Version
    {
        if ($this->device->firmware === null || $this->device->firmware === '') {
            return null;
        }
        try {
            return Version::parse($this->device->firmware);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
