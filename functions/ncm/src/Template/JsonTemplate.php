<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Template;

/**
 * Renders REST bodies from a JSON template with placeholders.
 *
 * The template is decoded first and values are put into the decoded structure,
 * then the result is encoded with json_encode(). Values can therefore never
 * break out of a JSON string (no string concatenation of JSON).
 *
 * - "{name}" as a whole string is replaced by the typed value (int, bool, list, string)
 * - "x {name} y" inside a string is replaced textually
 * - placeholders in object keys are allowed: {"server_{priority}": ...}
 * - a key ending in "?" is optional: the member is dropped if its value is unset,
 *   the "?" is removed from the key otherwise
 * - an unset placeholder in a mandatory member is an error
 */
final class JsonTemplate
{
    private const WHOLE = '/^\{([a-z][a-z0-9_]*)\}$/';

    private const PART = '/\{([a-z][a-z0-9_]*)\}/';

    /**
     * @param array<string, mixed> $values
     * @return array<mixed>|null decoded result, null for an empty template
     */
    public function render(string $template, array $values): ?array
    {
        if (trim($template) === '') {
            return null;
        }
        try {
            $data = json_decode($template, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new TemplateException('Invalid JSON body template: '.$e->getMessage());
        }
        if (! is_array($data)) {
            throw new TemplateException('JSON body template must be an object or array');
        }
        $result = $this->walk($data, $values);

        return is_array($result) ? $result : null;
    }

    /** @return list<string> all placeholder names used in the template */
    public function placeholders(string $template): array
    {
        preg_match_all(self::PART, $template, $m);

        return array_values(array_unique($m[1]));
    }

    /** @param array<string, mixed> $values */
    private function walk(mixed $node, array $values): mixed
    {
        if (is_array($node)) {
            $isList = array_is_list($node);
            $out = [];
            foreach ($node as $key => $child) {
                $optional = false;
                if (! $isList) {
                    $key = (string) $key;
                    if (str_ends_with($key, '?')) {
                        $optional = true;
                        $key = substr($key, 0, -1);
                    }
                    try {
                        $key = $this->substitute($key, $values);
                    } catch (TemplateException $e) {
                        if ($optional) {
                            continue;
                        }
                        throw $e;
                    }
                }
                try {
                    $value = $this->walk($child, $values);
                } catch (TemplateException $e) {
                    if ($optional) {
                        continue;
                    }
                    throw $e;
                }
                if ($isList) {
                    $out[] = $value;
                } else {
                    $out[$key] = $value;
                }
            }

            return $out;
        }
        if (is_string($node)) {
            if (preg_match(self::WHOLE, $node, $m)) {
                $v = $values[$m[1]] ?? null;
                if ($v === null || $v === '' || $v === []) {
                    throw new TemplateException("Missing value for '{$m[1]}'");
                }

                return $v;
            }

            return $this->substitute($node, $values);
        }

        return $node;
    }

    /** @param array<string, mixed> $values */
    private function substitute(string $s, array $values): string
    {
        return (string) preg_replace_callback(self::PART, static function (array $m) use ($values): string {
            $v = $values[$m[1]] ?? null;
            if ($v === null || $v === '' || $v === [] || is_array($v)) {
                throw new TemplateException("Missing value for '{$m[1]}'");
            }

            return is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
        }, $s);
    }
}
