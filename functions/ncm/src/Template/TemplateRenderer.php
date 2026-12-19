<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Template;

/**
 * Renders command templates written in the bracket notation of vendor docs.
 *
 *   ntp server {ip}[ min-poll {minpoll}][ {iburst}]
 *
 * - {name}            placeholder, replaced by the value of "name"
 * - {name|join:,}     list placeholder, items joined with "," (default: one space)
 * - {name|upper}      also: lower
 * - [ ... ]           optional group: rendered only if every placeholder inside is set;
 *                     groups can be nested
 * - \[ \] \{ \} \\    literal characters
 *
 * A value is "unset" when it is null, "" or an empty list. An unset placeholder
 * outside any optional group is an error. Values are inserted verbatim: they must
 * have been validated before (see InputValidator), the renderer only re-checks
 * that no line breaks slip through.
 */
final class TemplateRenderer
{
    /** @var array<string, list<array<int, mixed>>> parsed template cache */
    private array $cache = [];

    /**
     * @param array<string, string|int|list<string|int>|null> $values
     */
    public function render(string $template, array $values): string
    {
        $nodes = $this->cache[$template] ??= $this->parse($template);
        $result = $this->renderNodes($nodes, $values, false);
        if ($result === null) {
            // only possible if the whole template is optional and unset
            return '';
        }
        if (preg_match('/[\r\n\x00]/', $result)) {
            throw new TemplateException('Rendered command contains a line break');
        }

        return $result;
    }

    /** @return list<string> names of all placeholders in the template */
    public function placeholders(string $template): array
    {
        $names = [];
        $walk = function (array $nodes) use (&$walk, &$names): void {
            foreach ($nodes as $node) {
                if ($node[0] === 'var') {
                    $names[$node[1]] = true;
                } elseif ($node[0] === 'opt') {
                    $walk($node[1]);
                }
            }
        };
        $walk($this->cache[$template] ??= $this->parse($template));

        return array_keys($names);
    }

    /**
     * @return list<array<int, mixed>> nodes: ['text', string] | ['var', name, filters] | ['opt', nodes]
     */
    private function parse(string $template): array
    {
        $pos = 0;
        $nodes = $this->parseUntil($template, $pos, null);
        if ($pos < strlen($template)) {
            throw new TemplateException("Unexpected ']' at position $pos in template: $template");
        }

        return $nodes;
    }

    /** @return list<array<int, mixed>> */
    private function parseUntil(string $t, int &$pos, ?string $end): array
    {
        $nodes = [];
        $text = '';
        $len = strlen($t);
        while ($pos < $len) {
            $c = $t[$pos];
            if ($c === '\\') {
                if ($pos + 1 >= $len) {
                    throw new TemplateException("Dangling backslash in template: $t");
                }
                $text .= $t[$pos + 1];
                $pos += 2;

                continue;
            }
            if ($c === ']') {
                if ($end !== ']') {
                    break;
                }
                $pos++;
                if ($text !== '') {
                    $nodes[] = ['text', $text];
                }

                return $nodes;
            }
            if ($c === '[') {
                if ($text !== '') {
                    $nodes[] = ['text', $text];
                    $text = '';
                }
                $pos++;
                $inner = $this->parseUntil($t, $pos, ']');
                $nodes[] = ['opt', $inner];

                continue;
            }
            if ($c === '{') {
                $close = strpos($t, '}', $pos);
                if ($close === false) {
                    throw new TemplateException("Unclosed '{' in template: $t");
                }
                $spec = substr($t, $pos + 1, $close - $pos - 1);
                $parts = explode('|', $spec);
                $name = trim(array_shift($parts));
                if (! preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                    throw new TemplateException("Invalid placeholder '{$spec}' in template: $t");
                }
                $filters = [];
                foreach ($parts as $f) {
                    [$fname, $arg] = array_pad(explode(':', $f, 2), 2, null);
                    if (! in_array($fname, ['join', 'upper', 'lower'], true)) {
                        throw new TemplateException("Unknown filter '$fname' in template: $t");
                    }
                    $filters[] = [$fname, $arg];
                }
                if ($text !== '') {
                    $nodes[] = ['text', $text];
                    $text = '';
                }
                $nodes[] = ['var', $name, $filters];
                $pos = $close + 1;

                continue;
            }
            if ($c === '}') {
                throw new TemplateException("Unexpected '}' at position $pos in template: $t");
            }
            $text .= $c;
            $pos++;
        }
        if ($end === ']') {
            throw new TemplateException("Unclosed '[' in template: $t");
        }
        if ($text !== '') {
            $nodes[] = ['text', $text];
        }

        return $nodes;
    }

    /**
     * @param list<array<int, mixed>> $nodes
     * @param array<string, mixed> $values
     * @return string|null null if an optional group lacks a value
     */
    private function renderNodes(array $nodes, array $values, bool $optional): ?string
    {
        $out = '';
        foreach ($nodes as $node) {
            switch ($node[0]) {
                case 'text':
                    $out .= $node[1];
                    break;
                case 'opt':
                    $out .= $this->renderNodes($node[1], $values, true) ?? '';
                    break;
                case 'var':
                    $value = $this->format($values[$node[1]] ?? null, $node[2]);
                    if ($value === null) {
                        if ($optional) {
                            return null;
                        }
                        throw new TemplateException("Missing value for '{$node[1]}'");
                    }
                    $out .= $value;
                    break;
            }
        }

        return $out;
    }

    /** @param list<array{0: string, 1: ?string}> $filters */
    private function format(mixed $value, array $filters): ?string
    {
        if ($value === null || $value === '' || $value === [] || $value === false) {
            return null;
        }
        $join = ' ';
        $case = null;
        foreach ($filters as [$name, $arg]) {
            if ($name === 'join') {
                $join = $arg ?? ' ';
            } else {
                $case = $name;
            }
        }
        $s = is_array($value) ? implode($join, array_map('strval', $value)) : (string) $value;

        return match ($case) {
            'upper' => strtoupper($s),
            'lower' => strtolower($s),
            default => $s,
        };
    }
}
