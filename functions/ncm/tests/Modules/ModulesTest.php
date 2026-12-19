<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Tests\Modules;

use PhpIpam\Ncm\DeviceContext;
use PhpIpam\Ncm\Engine;
use PhpIpam\Ncm\Fixture\FixtureRunner;
use PhpIpam\Ncm\UnsupportedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Loads every shipped module and runs the fixtures inside them.
 * A broken module or a changed command shows up here, without hardware.
 */
final class ModulesTest extends TestCase
{
    private static ?Engine $engine = null;

    private static function engine(): Engine
    {
        return self::$engine ??= Engine::create();
    }

    public function testAllModulesLoad(): void
    {
        self::assertSame([], self::engine()->modules->errors());
        self::assertArrayHasKey('aruba-aos-s', self::engine()->modules->all());
        self::assertArrayHasKey('aruba-aos-cx', self::engine()->modules->all());
    }

    /** @return iterable<string, array{string, string}> */
    public static function fixtures(): iterable
    {
        foreach (self::engine()->modules->all() as $module) {
            foreach ($module->tests as $case) {
                yield $module->id.': '.$case->name => [$module->id, $case->name];
            }
        }
    }

    #[DataProvider('fixtures')]
    public function testFixture(string $moduleId, string $name): void
    {
        $module = self::engine()->modules->get($moduleId);
        foreach ($module->tests as $case) {
            if ($case->name === $name) {
                self::assertNull((new FixtureRunner(self::engine()))->runCase($module, $case));

                return;
            }
        }
        self::fail("fixture $name not found");
    }

    public function testFullSshPlanForConfigService(): void
    {
        $plan = self::engine()->plan(new DeviceContext('aruba-aos-s', 'KB.16.10.0010'), 'vlan.add', ['vlan_id' => '10'], 'ssh');
        self::assertSame(
            ['no page', 'configure terminal', 'vlan 10', 'exit', 'end', 'write memory', 'logout'],
            array_map(static fn ($c) => $c->command, $plan->commands),
        );
        self::assertSame('y', $plan->commands[6]->answer);
    }

    public function testExecServiceDoesNotEnterConfigOrSave(): void
    {
        $plan = self::engine()->plan(new DeviceContext('aruba-aos-cx', 'FL.10.13.1000'), 'config.backup', ['server' => '192.0.2.1', 'filename' => 'a.cfg'], 'ssh');
        self::assertSame(['session', 'service', 'logout'], array_values(array_unique(array_map(static fn ($c) => $c->phase, $plan->commands))));
    }

    public function testIdentify(): void
    {
        $repo = self::engine()->modules;
        $s = $repo->identify('.1.3.6.1.4.1.11.2.3.7.11.160', 'HP J9850A Switch 5406Rzl2, revision KB.16.10.0010, ROM KB.16.01.0008 (/ws/swbuildm/rel_charleston_qaoff/code/build/bom(swbuildm_rel_charleston_qaoff_rel_charleston))');
        self::assertNotNull($s);
        self::assertSame(['aruba-aos-s', 'KB.16.10.0010', 'J9850A'], [$s->moduleId, $s->firmware, $s->model]);

        $cx = $repo->identify('1.3.6.1.4.1.47196.4.1.1.1.302', 'Aruba JL658A 6300M 24SFP+ 4SFP56 Swch FL.10.13.1000');
        self::assertNotNull($cx);
        self::assertSame(['aruba-aos-cx', 'FL.10.13.1000', 'JL658A'], [$cx->moduleId, $cx->firmware, $cx->model]);

        self::assertNull($repo->identify('1.3.6.1.4.1.11.2.3.9.1', 'HP LaserJet'));
    }

    public function testUnsupportedServiceProtocol(): void
    {
        $this->expectException(UnsupportedException::class);
        self::engine()->plan(new DeviceContext('aruba-aos-cx', 'FL.10.13.1000'), 'snmp_community.add', ['community' => 'x'], 'rest');
    }

    public function testParametersForMixedSelection(): void
    {
        $params = self::engine()->parameters('dns.add', ['aruba-aos-s', 'aruba-aos-cx']);
        self::assertSame(['ip', 'vrf', 'priority'], array_keys($params));
    }

    public function testPreviewText(): void
    {
        $plan = self::engine()->plan(new DeviceContext('aruba-aos-s', 'KB.16.10.0010'), 'vlan.add', ['vlan_id' => '10', 'name' => 'Office'], 'rest');
        self::assertSame(
            "POST /rest/v8/login-sessions    # login\nPOST /rest/v8/vlans\n  {\"vlan_id\":10,\"name\":\"Office\"}\nDELETE /rest/v8/login-sessions    # logout",
            $plan->toText(),
        );
    }
}
