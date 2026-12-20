<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Tests\Export;

use PhpIpam\Ncm\Export\ExportDevice;
use PhpIpam\Ncm\Export\ExportResult;
use PhpIpam\Ncm\Export\ExporterFactory;
use PhpIpam\Ncm\Export\PrtgExporter;
use PhpIpam\Ncm\NcmException;
use PhpIpam\Ncm\Transport\HttpClient;
use PhpIpam\Ncm\Transport\HttpResponse;
use PhpIpam\Ncm\Transport\TransportException;
use PHPUnit\Framework\TestCase;

final class PrtgExporterTest extends TestCase
{
    private function client(array $responses): HttpClient
    {
        return new class($responses) implements HttpClient
        {
            public array $urls = [];

            public function __construct(private array $responses) {}

            public function request(string $method, string $url, array $headers = [], ?string $body = null): HttpResponse
            {
                $this->urls[] = $url;
                $r = array_shift($this->responses);
                if ($r instanceof \Throwable) {
                    throw $r;
                }

                return $r;
            }
        };
    }

    private function device(): ExportDevice
    {
        return new ExportDevice('sw-core-1', '10.0.0.5', 'aruba-aos-s', 'J9850A');
    }

    public function test_creates_device_from_template_and_resumes_it(): void
    {
        $http = $this->client([
            new HttpResponse(200, [], '{"devices":[]}'),
            new HttpResponse(302, ['location' => ['/device.htm?id=4711']], ''),
            new HttpResponse(200, [], ''),
        ]);
        $result = (new PrtgExporter($http, 'https://prtg.test', 'tok en', 100, 200))->export($this->device());

        self::assertSame(ExportResult::CREATED, $result->status);
        self::assertStringContainsString('4711', $result->message);
        self::assertStringContainsString('filter_host=10.0.0.5', $http->urls[0]);
        self::assertStringContainsString('/api/duplicateobject.htm?id=200&name=sw-core-1&host=10.0.0.5&targetid=100&apitoken=tok+en', $http->urls[1]);
        self::assertStringContainsString('/api/pause.htm?id=4711&action=1', $http->urls[2]);
    }

    public function test_existing_device_is_not_cloned(): void
    {
        $http = $this->client([new HttpResponse(200, [], '{"devices":[{"objid":99,"host":"10.0.0.5"}]}')]);
        $result = (new PrtgExporter($http, 'https://prtg.test', 't', 100, 200))->export($this->device());

        self::assertSame(ExportResult::EXISTS, $result->status);
        self::assertCount(1, $http->urls);
    }

    public function test_template_per_module_and_skip_without_template(): void
    {
        $http = $this->client([
            new HttpResponse(200, [], '{"devices":[]}'),
            new HttpResponse(302, ['location' => ['/device.htm?id=5']], ''),
            new HttpResponse(200, [], ''),
        ]);
        (new PrtgExporter($http, 'https://prtg.test', 't', 1, null, ['aruba-aos-s' => 77]))->export($this->device());
        self::assertStringContainsString('duplicateobject.htm?id=77&', $http->urls[1]);

        $none = (new PrtgExporter($this->client([]), 'https://prtg.test', 't', 1))->export($this->device());
        self::assertSame(ExportResult::SKIPPED, $none->status);
    }

    public function test_failures_never_show_the_token(): void
    {
        $http = $this->client([new TransportException('HTTP GET https://prtg.test/api/table.json?apitoken=se%2Fcret failed: timeout')]);
        $result = (new PrtgExporter($http, 'https://prtg.test', 'se/cret', 1, 2))->export($this->device());

        self::assertSame(ExportResult::FAILED, $result->status);
        self::assertStringNotContainsString('se%2Fcret', $result->message);
        self::assertFalse($result->ok());

        $bad = (new PrtgExporter($this->client([new HttpResponse(401, [], '')]), 'https://prtg.test', 't', 1, 2))->export($this->device());
        self::assertSame(ExportResult::FAILED, $bad->status);
    }

    public function test_factory_checks_class_and_options(): void
    {
        $list = ExporterFactory::fromConfig(['prtg' => ['class' => PrtgExporter::class, 'url' => 'https://prtg.test/', 'apitoken' => 'x', 'group_id' => 3, 'template_id' => 4]]);
        self::assertSame('PRTG', $list['prtg']->name());

        $this->expectException(NcmException::class);
        ExporterFactory::fromConfig(['x' => ['class' => \stdClass::class]]);
    }
}
