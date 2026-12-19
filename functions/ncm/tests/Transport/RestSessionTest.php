<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Tests\Transport;

use PhpIpam\Ncm\DeviceContext;
use PhpIpam\Ncm\Engine;
use PhpIpam\Ncm\Transport\Credentials;
use PhpIpam\Ncm\Transport\HttpClient;
use PhpIpam\Ncm\Transport\HttpResponse;
use PhpIpam\Ncm\Transport\Runner;
use PHPUnit\Framework\TestCase;

final class RestSessionTest extends TestCase
{
    /** @param list<HttpResponse> $responses */
    private static function fake(array $responses): HttpClient
    {
        return new class($responses) implements HttpClient
        {
            /** @var list<array{string, string, array<string, string>, ?string}> */
            public array $calls = [];

            public function __construct(private array $responses) {}

            public function request(string $method, string $url, array $headers = [], ?string $body = null): HttpResponse
            {
                $this->calls[] = [$method, $url, $headers, $body];

                return array_shift($this->responses) ?? new HttpResponse(500, [], 'no more responses');
            }
        };
    }

    private const SECRET = 'S3cr3t!"pw';

    public function testAosSCookieFlowAndRedaction(): void
    {
        $http = self::fake([
            new HttpResponse(201, [], '{"uri":"/login-sessions","cookie":"sessionId=abc123XYZ"}'),
            new HttpResponse(201, [], '{"vlan_id":10,"name":"Office"}'),
            new HttpResponse(204, [], ''),
        ]);
        $plan = Engine::create()->plan(new DeviceContext('aruba-aos-s', 'KB.16.10.0010'), 'vlan.add', ['vlan_id' => 10, 'name' => 'Office'], 'rest');
        $result = (new Runner(httpFactory: static fn () => $http))->run($plan, new Credentials('192.0.2.5', 'admin', self::SECRET));

        self::assertTrue($result->ok, (string) $result->error);
        self::assertSame(['POST', 'https://192.0.2.5/rest/v8/login-sessions'], array_slice($http->calls[0], 0, 2));
        self::assertSame(json_encode(['userName' => 'admin', 'password' => self::SECRET]), $http->calls[0][3]);
        self::assertSame('sessionId=abc123XYZ', $http->calls[1][2]['Cookie']);
        self::assertSame('{"vlan_id":10,"name":"Office"}', $http->calls[1][3]);
        self::assertSame(['DELETE', 'https://192.0.2.5/rest/v8/login-sessions'], array_slice($http->calls[2], 0, 2));

        $log = $result->transcript->toText();
        self::assertStringNotContainsString('S3cr3t', $log);
        self::assertStringNotContainsString('abc123XYZ', $log);
        self::assertStringContainsString('******', $log);
    }

    public function testHttpErrorStopsButLogsOut(): void
    {
        $http = self::fake([
            new HttpResponse(200, ['set-cookie' => ['id=xyz; Path=/; HttpOnly']], ''),
            new HttpResponse(400, [], '{"message":"VLAN exists"}'),
            new HttpResponse(200, [], ''),
        ]);
        $plan = Engine::create()->plan(new DeviceContext('aruba-aos-cx', 'FL.10.13.1000'), 'vlan.add', ['vlan_id' => 10], 'rest');
        $result = (new Runner(httpFactory: static fn () => $http))->run($plan, new Credentials('sw1', 'admin', 'pw'));

        self::assertFalse($result->ok);
        self::assertStringContainsString('HTTP 400', (string) $result->error);
        self::assertSame('username=admin&password=pw', $http->calls[0][3]);
        self::assertSame('id=xyz', $http->calls[1][2]['Cookie']);
        self::assertSame(['POST', 'https://sw1/rest/v10.09/logout'], array_slice($http->calls[2], 0, 2));
    }

    public function testLoginFailure(): void
    {
        $http = self::fake([new HttpResponse(401, [], 'denied')]);
        $plan = Engine::create()->plan(new DeviceContext('aruba-aos-s', 'KB.16.10.0010'), 'vlan.delete', ['vlan_id' => 10], 'rest');
        $result = (new Runner(httpFactory: static fn () => $http))->run($plan, new Credentials('sw1', 'admin', 'pw'));

        self::assertFalse($result->ok);
        self::assertSame('REST login failed with HTTP 401', $result->error);
        self::assertCount(1, $http->calls); // no logout without a session
    }
}
