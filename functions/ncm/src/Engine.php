<?php

declare(strict_types=1);

namespace PhpIpam\Ncm;

use PhpIpam\Ncm\Catalog\Catalog;
use PhpIpam\Ncm\Catalog\ParameterDefinition;
use PhpIpam\Ncm\Condition\ConditionEvaluator;
use PhpIpam\Ncm\Module\Command;
use PhpIpam\Ncm\Module\Module;
use PhpIpam\Ncm\Module\ModuleRepository;
use PhpIpam\Ncm\Module\Variant;
use PhpIpam\Ncm\Plan\Plan;
use PhpIpam\Ncm\Plan\PlannedCommand;
use PhpIpam\Ncm\Plan\PlannedRequest;
use PhpIpam\Ncm\Template\JsonTemplate;
use PhpIpam\Ncm\Template\TemplateRenderer;
use PhpIpam\Ncm\Validation\InputValidator;

/**
 * The interpreter: turns "service + typed input + device" into a Plan.
 * No network, no database, no phpIPAM dependency.
 */
final class Engine
{
    private readonly InputValidator $validator;

    private readonly ConditionEvaluator $conditions;

    private readonly TemplateRenderer $cli;

    private readonly JsonTemplate $json;

    public function __construct(public readonly Catalog $catalog, public readonly ModuleRepository $modules)
    {
        $this->validator = new InputValidator;
        $this->conditions = new ConditionEvaluator;
        $this->cli = new TemplateRenderer;
        $this->json = new JsonTemplate;
    }

    /** Builds catalog and modules from the default directories plus optional extra module directories. */
    public static function create(array $extraModuleDirs = []): self
    {
        $base = dirname(__DIR__);
        $catalog = Catalog::fromFile($base.'/catalog/services.xml');

        return new self($catalog, ModuleRepository::fromDirectories($catalog, [$base.'/modules', ...$extraModuleDirs]));
    }

    /**
     * Parameters a form must show for a service and a set of modules:
     * the catalog parameters plus device specific ones of the selected modules.
     *
     * @param list<string> $moduleIds
     * @return array<string, ParameterDefinition>
     */
    public function parameters(string $serviceId, array $moduleIds = []): array
    {
        $params = $this->catalog->get($serviceId)->parameters;
        foreach ($moduleIds as $id) {
            $impl = $this->modules->get($id)->service($serviceId);
            foreach ($impl?->extraParameters ?? [] as $name => $def) {
                $params[$name] ??= $def;
            }
        }

        return $params;
    }

    /** @return list<string> protocols that can run the service on this device */
    public function protocolsFor(DeviceContext $device, string $serviceId): array
    {
        $module = $this->modules->get($device->moduleId);
        $impl = $module->service($serviceId);
        if ($impl === null) {
            return [];
        }
        $result = [];
        if ($module->ssh && $this->pick($impl->ssh, $device)) {
            $result[] = 'ssh';
        }
        if ($module->rest && $this->pick($impl->rest, $device)) {
            $result[] = 'rest';
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $input raw user input
     *
     * @throws Validation\ValidationException invalid input
     * @throws UnsupportedException service/protocol not available for this device
     */
    public function plan(DeviceContext $device, string $serviceId, array $input, string $protocol): Plan
    {
        $service = $this->catalog->get($serviceId);
        $module = $this->modules->get($device->moduleId);
        $impl = $module->service($serviceId)
            ?? throw new UnsupportedException("{$module->name} does not support '{$serviceId}'");

        $definitions = $service->parameters + $impl->extraParameters;
        // Input for parameters of other modules in a mixed selection is ignored here.
        $values = $this->validator->validate($definitions, array_intersect_key($input, $definitions));

        return match ($protocol) {
            'ssh' => $this->planSsh($module, $device, $service->kind, $impl->ssh, $definitions, $values, $serviceId),
            'rest' => $this->planRest($module, $device, $impl->rest, $values, $serviceId),
            default => throw new UnsupportedException("Unknown protocol '$protocol'"),
        };
    }

    /**
     * @param list<Variant> $variants
     * @param array<string, ParameterDefinition> $definitions
     * @param array<string, mixed> $values
     */
    private function planSsh(Module $module, DeviceContext $device, string $kind, array $variants, array $definitions, array $values, string $serviceId): Plan
    {
        $profile = $module->ssh ?? throw new UnsupportedException("{$module->name} has no SSH support");
        $variant = $this->pick($variants, $device)
            ?? throw new UnsupportedException("{$module->name} has no SSH implementation of '{$serviceId}' for firmware ".($device->firmware ?? 'unknown'));

        $cliValues = [];
        foreach ($values as $name => $value) {
            $value = $this->map($variant, $name, $value);
            if (is_bool($value)) {
                // unmapped boolean: true renders the parameter name (e.g. "iburst"), false is unset
                $value = $value ? $name : null;
            }
            $cliValues[$name] = $value;
        }

        $commands = [];
        $add = function (array $list, string $phase, array $vals) use (&$commands): void {
            /** @var Command $c */
            foreach ($list as $c) {
                $line = $this->cli->render($c->template, $vals);
                if ($line === '' && trim($c->template) !== '') {
                    continue; // fully optional line without values
                }
                $commands[] = new PlannedCommand($line, $phase, $c->expect, $c->answer, $c->timeout);
            }
        };
        $add($profile->sessionStart, 'session', []);
        if ($kind === 'config') {
            $add($profile->configEnter, 'config-enter', []);
        }
        $add($variant->commands, 'service', $cliValues);
        if ($kind === 'config') {
            $add($profile->configExit, 'config-exit', []);
            $add($profile->save, 'save', []);
        }
        $add($profile->logout, 'logout', []);

        return new Plan($device, $serviceId, 'ssh', commands: $commands, ssh: $profile);
    }

    /**
     * @param list<Variant> $variants
     * @param array<string, mixed> $values
     */
    private function planRest(Module $module, DeviceContext $device, array $variants, array $values, string $serviceId): Plan
    {
        $profile = $module->rest ?? throw new UnsupportedException("{$module->name} has no REST support");
        $variant = $this->pick($variants, $device)
            ?? throw new UnsupportedException("{$module->name} has no REST implementation of '{$serviceId}' for firmware ".($device->firmware ?? 'unknown'));

        $api = null;
        foreach ($profile->apiVersions as $candidate) {
            if ($this->conditions->evaluate($candidate['when'], $device)) {
                $api = $candidate['value'];
                break;
            }
        }
        if ($api === null) {
            throw new UnsupportedException("{$module->name}: no REST API version for firmware ".($device->firmware ?? 'unknown'));
        }
        $base = $this->cli->render($profile->base, ['api' => $api]);

        $typed = ['api' => $api];
        $pathValues = ['api' => rawurlencode($api)];
        foreach ($values as $name => $value) {
            $value = $this->map($variant, $name, $value);
            $typed[$name] = $value;
            $pathValues[$name] = match (true) {
                $value === null, $value === false => null,
                $value === true => 'true',
                is_array($value) => implode(',', array_map(static fn ($v) => rawurlencode((string) $v), $value)),
                default => rawurlencode((string) $value),
            };
        }

        $requests = [];
        foreach ($variant->requests as $r) {
            $requests[] = new PlannedRequest(
                method: $r->method,
                path: $this->cli->render($r->path, $pathValues),
                body: $r->body === null ? null : $this->json->render($r->body, $typed),
                encoding: $r->encoding,
            );
        }

        return new Plan($device, $serviceId, 'rest', requests: $requests, rest: $profile, apiBase: $base);
    }

    /** @param list<Variant> $variants */
    private function pick(array $variants, DeviceContext $device): ?Variant
    {
        foreach ($variants as $v) {
            if ($this->conditions->evaluate($v->when, $device)) {
                return $v;
            }
        }

        return null;
    }

    private function map(Variant $variant, string $name, mixed $value): mixed
    {
        if (! isset($variant->maps[$name]) || $value === null) {
            return $value;
        }
        $map = $variant->maps[$name];
        $translate = static function (mixed $v) use ($map): mixed {
            $key = is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
            if (! array_key_exists($key, $map)) {
                return $v;
            }

            if (str_starts_with($map[$key], '!')) {
                // "!reason" marks a value the device cannot do
                throw new UnsupportedException(trim(substr($map[$key], 1)) ?: "'$key' is not supported by this device");
            }

            return $map[$key] === '' ? null : $map[$key];
        };

        return is_array($value) ? array_map($translate, $value) : $translate($value);
    }
}
