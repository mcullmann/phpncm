<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Validation;

use PhpIpam\Ncm\Catalog\ParameterDefinition;

/**
 * Validates and normalises user input against parameter definitions.
 *
 * This is the injection barrier: values end up in CLI sessions and JSON bodies,
 * so control characters (including CR/LF) are rejected for every type, and
 * free text may not contain quotes or backslashes.
 */
final class InputValidator
{
    private const NAME = '/^[A-Za-z0-9_.\-]+$/';

    private const HOSTNAME = '/^(?=.{1,253}$)([A-Za-z0-9]([A-Za-z0-9\-]{0,61}[A-Za-z0-9])?)(\.[A-Za-z0-9]([A-Za-z0-9\-]{0,61}[A-Za-z0-9])?)*$/';

    private const FILENAME = '/^[A-Za-z0-9_.\-\/]+$/';

    /**
     * @param array<string, ParameterDefinition> $definitions
     * @param array<string, mixed> $input raw input, e.g. from a form
     * @return array<string, int|bool|string|list<int|string>|null> normalised values; null = not set
     *
     * @throws ValidationException
     */
    public function validate(array $definitions, array $input): array
    {
        $errors = [];
        $values = [];

        foreach (array_keys($input) as $key) {
            if (! isset($definitions[$key])) {
                $errors[(string) $key] = 'unknown parameter';
            }
        }

        foreach ($definitions as $name => $def) {
            $raw = $input[$name] ?? null;
            if ($this->isEmpty($raw) && $def->default !== null) {
                $raw = $def->default;
            }
            if ($this->isEmpty($raw)) {
                if ($def->required) {
                    $errors[$name] = 'is required';
                }
                $values[$name] = null;

                continue;
            }
            try {
                $values[$name] = $this->value($def, $raw);
            } catch (\InvalidArgumentException $e) {
                $errors[$name] = $e->getMessage();
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $values;
    }

    /** @return int|bool|string|list<int|string> */
    public function value(ParameterDefinition $def, mixed $raw): int|bool|string|array
    {
        if ($def->type === 'list') {
            $items = is_array($raw) ? array_values($raw) : preg_split('/[\s,]+/', trim((string) $raw), -1, PREG_SPLIT_NO_EMPTY);
            if ($def->maxItems !== null && count($items) > $def->maxItems) {
                throw new \InvalidArgumentException("at most {$def->maxItems} values allowed");
            }
            $itemDef = new ParameterDefinition($def->name, (string) $def->itemType, min: $def->min, max: $def->max, maxLength: $def->maxLength, values: $def->values);
            $result = [];
            foreach ($items as $item) {
                $v = $this->scalar($itemDef, $item);
                if (is_bool($v)) {
                    throw new \InvalidArgumentException('lists of booleans are not supported');
                }
                $result[] = $v;
            }

            return $result;
        }

        return $this->scalar($def, $raw);
    }

    private function scalar(ParameterDefinition $def, mixed $raw): int|bool|string
    {
        if (is_bool($raw)) {
            if ($def->type !== 'bool') {
                throw new \InvalidArgumentException('must be a '.$def->type);
            }

            return $raw;
        }
        if (! is_scalar($raw)) {
            throw new \InvalidArgumentException('must be a single value');
        }
        $s = trim((string) $raw);
        if (preg_match('/[\x00-\x1F\x7F]/', (string) $raw)) {
            throw new \InvalidArgumentException('contains control characters');
        }
        if (! mb_check_encoding($s, 'UTF-8')) {
            throw new \InvalidArgumentException('is not valid UTF-8');
        }
        if ($def->maxLength !== null && mb_strlen($s) > $def->maxLength) {
            throw new \InvalidArgumentException("is longer than {$def->maxLength} characters");
        }

        switch ($def->type) {
            case 'int':
                if (! preg_match('/^-?\d{1,18}$/', $s)) {
                    throw new \InvalidArgumentException('must be a whole number');
                }
                $i = (int) $s;
                if ($def->min !== null && $i < $def->min) {
                    throw new \InvalidArgumentException("must be at least {$def->min}");
                }
                if ($def->max !== null && $i > $def->max) {
                    throw new \InvalidArgumentException("must be at most {$def->max}");
                }

                return $i;
            case 'bool':
                $b = filter_var($s, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($b === null) {
                    throw new \InvalidArgumentException('must be true or false');
                }

                return $b;
            case 'ipv4':
                return filter_var($s, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $s : throw new \InvalidArgumentException('must be an IPv4 address');
            case 'ipv6':
                return filter_var($s, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? $s : throw new \InvalidArgumentException('must be an IPv6 address');
            case 'ip':
                return filter_var($s, FILTER_VALIDATE_IP) !== false ? $s : throw new \InvalidArgumentException('must be an IP address');
            case 'hostname':
                return preg_match(self::HOSTNAME, $s) ? $s : throw new \InvalidArgumentException('must be a host name');
            case 'host':
                return filter_var($s, FILTER_VALIDATE_IP) !== false || preg_match(self::HOSTNAME, $s) ? $s : throw new \InvalidArgumentException('must be an IP address or host name');
            case 'name':
                return preg_match(self::NAME, $s) ? $s : throw new \InvalidArgumentException('may only contain letters, digits, "_", "-" and "."');
            case 'filename':
                if (! preg_match(self::FILENAME, $s) || str_contains($s, '..')) {
                    throw new \InvalidArgumentException('is not a valid file name');
                }

                return $s;
            case 'text':
                if (preg_match('/["\'`\\\\]/', $s)) {
                    throw new \InvalidArgumentException('may not contain quotes or backslashes');
                }

                return $s;
            case 'enum':
                return in_array($s, $def->values, true) ? $s : throw new \InvalidArgumentException('must be one of '.implode(', ', $def->values));
        }

        throw new \InvalidArgumentException('unsupported type '.$def->type);
    }

    private function isEmpty(mixed $v): bool
    {
        return $v === null || $v === '' || $v === [];
    }
}
