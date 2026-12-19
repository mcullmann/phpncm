<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Tests\Transport;

use PhpIpam\Ncm\DeviceContext;
use PhpIpam\Ncm\Engine;
use PhpIpam\Ncm\Plan\Plan;
use PhpIpam\Ncm\Transport\CliSession;
use PhpIpam\Ncm\Transport\ScriptedChannel;
use PhpIpam\Ncm\Transport\Transcript;
use PHPUnit\Framework\TestCase;

/** Runs AOS-S plans against a scripted device that behaves like the real CLI. */
final class CliSessionTest extends TestCase
{
    private const P = "\r\nSW01# ";

    private const C = "\r\nSW01(config)# ";

    private static function plan(string $service, array $input): Plan
    {
        return Engine::create()->plan(new DeviceContext('aruba-aos-s', 'KB.16.10.0010'), $service, $input, 'ssh');
    }

    private static function banner(): string
    {
        // AOS-S: copyright banner, "Press any key", then VT100 noise and the prompt
        return "HPE Aruba 5406Rzl2\r\nPress any key to continue\e[?25h";
    }

    public function testSuccessfulRunWithLoginBannerAndAnsi(): void
    {
        $channel = new ScriptedChannel(self::banner(), [
            ["\n", "\e[2J\e[1;1H\e[?25l".self::P],
            ["no page\n", 'no page'.self::P],
            ["configure terminal\n", 'configure terminal'.self::C],
            ["vlan 10\n", "vlan 10\r\nSW01(vlan-10)# "],
            ["name \"Office\"\n", "name \"Office\"\r\nSW01(vlan-10)# "],
            ["exit\n", 'exit'.self::C],
            ["end\n", 'end'.self::P],
            ["write memory\n", 'write memory'.self::P],
            ["logout\n", "logout\r\nDo you want to log out (y/n)? "],
            ['y', null],
        ]);
        $result = (new CliSession($channel, new Transcript, 2.0))->run(self::plan('vlan.add', ['vlan_id' => 10, 'name' => 'Office']));

        self::assertTrue($result->ok, (string) $result->error);
        self::assertTrue($result->saved);
        self::assertTrue($channel->done());
        self::assertCount(8, $result->steps);
    }

    public function testRejectedCommandStopsAndDoesNotSave(): void
    {
        $channel = new ScriptedChannel(self::P, [
            ["no page\n", 'no page'.self::P],
            ["configure terminal\n", 'configure terminal'.self::C],
            ["vlan 10\n", "vlan 10\r\nInvalid input: 10".self::C],
            // no "name", no "exit" of the service, no "write memory"
            ["end\n", 'end'.self::P],
            ["logout\n", "logout\r\nDo you want to log out (y/n)? "],
            ['y', null],
        ]);
        $result = (new CliSession($channel, new Transcript, 2.0))->run(self::plan('vlan.add', ['vlan_id' => 10, 'name' => 'Office']));

        self::assertFalse($result->ok);
        self::assertFalse($result->saved);
        self::assertStringContainsString("Device rejected 'vlan 10': Invalid input: 10", (string) $result->error);
        self::assertTrue($channel->done());
        $skipped = array_filter($result->steps, static fn ($s) => $s->error === 'skipped after an earlier error');
        self::assertCount(3, $skipped); // name, exit, write memory
    }

    public function testPagerIsAnsweredAndRemoved(): void
    {
        $channel = new ScriptedChannel(self::P, [
            ["no page\n", 'no page'.self::P],
            ["copy running-config tftp 192.0.2.1 a.cfg\n", "copy running-config tftp 192.0.2.1 a.cfg\r\nline1\r\n-- MORE --, next page: Space"],
            [' ', "\r\e[Kline2".self::P],
            ["logout\n", null],
        ]);
        $result = (new CliSession($channel, new Transcript, 2.0))->run(self::plan('config.backup', ['server' => '192.0.2.1', 'filename' => 'a.cfg']));

        self::assertTrue($result->ok, (string) $result->error);
        self::assertSame("line1\nline2", $result->serviceOutput());
    }

    public function testPtyLineEndingsSplitAcrossChunks(): void
    {
        $lines = '';
        for ($i = 0; $i < 40; $i++) {
            $lines .= "line $i\r\r\n";
        }
        $channel = new ScriptedChannel(self::P, [
            ["no page\n", 'no page'.self::P],
            ["show running-config\n", "show running-config\r\r\n".$lines.'SW01# '],
            ["logout\n", null],
        ]);
        $result = (new CliSession($channel, new Transcript, 2.0))->run(self::plan('config.show', []));

        self::assertTrue($result->ok, (string) $result->error);
        self::assertSame(implode("\n", array_map(static fn ($i) => "line $i", range(0, 39))), $result->serviceOutput());
    }

    public function testTimeoutIsReported(): void
    {
        $channel = new ScriptedChannel(self::P, [
            ["no page\n", 'no page'], // prompt never comes
        ]);
        $result = (new CliSession($channel, new Transcript, 0.6))->run(self::plan('vlan.delete', ['vlan_id' => 10]));

        self::assertFalse($result->ok);
        self::assertStringContainsString("Timeout after 1 s waiting for the prompt after 'no page'", (string) $result->error);
    }

    public function testTranscriptShowsRenderedSentReceived(): void
    {
        $channel = new ScriptedChannel(self::P, [
            ["no page\n", 'no page'.self::P],
            ["configure terminal\n", 'configure terminal'.self::C],
            ["no vlan 10\n", 'no vlan 10'.self::C],
            ["end\n", 'end'.self::P],
            ["write memory\n", 'write memory'.self::P],
            ["logout\n", null],
        ]);
        $transcript = new Transcript;
        (new CliSession($channel, $transcript, 2.0))->run(self::plan('vlan.delete', ['vlan_id' => 10]));

        $types = array_unique(array_column($transcript->entries(), 'type'));
        self::assertEqualsCanonicalizing(['rendered', 'sent', 'received'], array_values($types));
        self::assertStringContainsString('rendered [service] no vlan 10', $transcript->toText());
        self::assertStringContainsString('sent     no vlan 10\n', $transcript->toText());
    }
}
