<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Tests\Unit;

use PhpIpam\Ncm\Catalog\Catalog;
use PhpIpam\Ncm\Module\ModuleLoader;
use PhpIpam\Ncm\Module\ModuleRepository;
use PhpIpam\Ncm\NcmException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModuleLoaderTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/ncm-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($this->dir);
    }

    private static function catalog(): Catalog
    {
        return Catalog::fromFile(dirname(__DIR__, 2).'/catalog/services.xml');
    }

    private function module(string $services, string $extra = ''): string
    {
        $xml = <<<XML
<?xml version="1.0"?>
<module xmlns="urn:phpipam:ncm:module:2" schema="2" id="t" name="Test">
  <meta><vendor>V</vendor><platform>P</platform></meta>
  <identify><sysobjectid value="1.2.3."/></identify>
  <ssh>
    <prompt pattern="/#\$/"/>
    <error pattern="/Invalid/"/>
  </ssh>
  $services
  $extra
</module>
XML;
        $file = $this->dir.'/t.xml';
        file_put_contents($file, $xml);

        return $file;
    }

    public function testValidModule(): void
    {
        $m = (new ModuleLoader(self::catalog()))->load($this->module('<service id="vlan.delete"><ssh><cmd>no vlan {vlan_id}</cmd></ssh></service>'));
        self::assertSame('t', $m->id);
        self::assertSame(['ssh'], $m->protocols());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function invalid(): iterable
    {
        yield 'unknown service' => ['<service id="foo.bar"><ssh><cmd>x</cmd></ssh></service>', '', 'not in the catalog'];
        yield 'unknown placeholder' => ['<service id="vlan.delete"><ssh><cmd>no vlan {vlan}</cmd></ssh></service>', '', 'unknown placeholder'];
        yield 'broken template' => ['<service id="vlan.delete"><ssh><cmd>no vlan [{vlan_id}</cmd></ssh></service>', '', 'Unclosed'];
        yield 'bad condition' => ['<service id="vlan.delete"><ssh when="version >>= 1"><cmd>no vlan {vlan_id}</cmd></ssh></service>', '', 'invalid condition'];
        yield 'rest without profile' => ['<service id="vlan.delete"><rest><request method="DELETE" path="/v/{vlan_id}"/></rest></service>', '', 'no <rest> section'];
        yield 'map unknown param' => ['<service id="vlan.delete"><ssh><map param="x" from="a" to="b"/><cmd>no vlan {vlan_id}</cmd></ssh></service>', '', 'maps unknown parameter'];
        yield 'redefine catalog param' => ['<service id="vlan.delete"><param name="vlan_id" type="int"/><ssh><cmd>no vlan {vlan_id}</cmd></ssh></service>', '', 'redefines'];
        yield 'xsd violation' => ['<service id="vlan.delete"><telnet/></service>', '', 'does not match'];
        yield 'test for missing service' => ['<service id="vlan.delete"><ssh><cmd>no vlan {vlan_id}</cmd></ssh></service>', '<test name="x" service="vlan.add" protocol="ssh"><expect>x</expect></test>', 'does not implement'];
    }

    #[DataProvider('invalid')]
    public function testInvalidModules(string $services, string $extra, string $message): void
    {
        $this->expectException(NcmException::class);
        $this->expectExceptionMessage($message);
        (new ModuleLoader(self::catalog()))->load($this->module($services, $extra));
    }

    public function testDoctypeIsRefused(): void
    {
        $file = $this->dir.'/x.xml';
        file_put_contents($file, '<?xml version="1.0"?><!DOCTYPE m [<!ENTITY e SYSTEM "file:///etc/passwd">]><module>&e;</module>');
        $this->expectException(NcmException::class);
        (new ModuleLoader(self::catalog()))->load($file);
    }

    public function testRepositorySkipsBrokenModules(): void
    {
        $this->module('<service id="foo.bar"><ssh><cmd>x</cmd></ssh></service>');
        $repo = ModuleRepository::fromDirectories(self::catalog(), [$this->dir]);
        self::assertSame([], $repo->all());
        self::assertCount(1, $repo->errors());
    }
}
