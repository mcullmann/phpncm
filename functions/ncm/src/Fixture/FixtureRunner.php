<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Fixture;

use PhpIpam\Ncm\DeviceContext;
use PhpIpam\Ncm\Engine;
use PhpIpam\Ncm\Module\FixtureCase;
use PhpIpam\Ncm\Module\Module;
use PhpIpam\Ncm\NcmException;

/**
 * Runs the test cases shipped inside modules. A module PR can be reviewed
 * without hardware: the fixtures show exactly what will be sent.
 */
final class FixtureRunner
{
    public function __construct(private readonly Engine $engine) {}

    /** @return list<array{module: string, test: string, ok: bool, message: string}> */
    public function run(?string $moduleId = null): array
    {
        $results = [];
        foreach ($this->engine->modules->all() as $module) {
            if ($moduleId !== null && $module->id !== $moduleId) {
                continue;
            }
            foreach ($module->tests as $case) {
                $message = $this->runCase($module, $case);
                $results[] = ['module' => $module->id, 'test' => $case->name, 'ok' => $message === null, 'message' => $message ?? 'ok'];
            }
        }

        return $results;
    }

    /** @return string|null null on success, otherwise what went wrong */
    public function runCase(Module $module, FixtureCase $case): ?string
    {
        $device = new DeviceContext($module->id, $case->firmware, $case->model, $case->features);
        try {
            $plan = $this->engine->plan($device, $case->service, $case->input, $case->protocol);
        } catch (NcmException $e) {
            if ($case->expectedError !== null) {
                return str_contains($e->getMessage(), $case->expectedError)
                    ? null
                    : "expected error containing '{$case->expectedError}', got: ".$e->getMessage();
            }

            return 'unexpected error: '.$e->getMessage();
        }
        if ($case->expectedError !== null) {
            return "expected error containing '{$case->expectedError}', but a plan was built";
        }

        if ($case->protocol === 'ssh') {
            $actual = $plan->serviceCommands();
            if ($actual !== $case->expectedCommands) {
                return "commands differ\n  expected: ".json_encode($case->expectedCommands)."\n  actual:   ".json_encode($actual);
            }

            return null;
        }

        $actual = array_map(static fn ($r) => [
            'method' => $r->method,
            'path' => $plan->apiBase.$r->path,
            'body' => $r->body,
        ], $plan->requests);
        if ($actual !== $case->expectedRequests) {
            $enc = static fn ($v) => json_encode($v, JSON_UNESCAPED_SLASHES);

            return "requests differ\n  expected: ".$enc($case->expectedRequests)."\n  actual:   ".$enc($actual);
        }

        return null;
    }
}
