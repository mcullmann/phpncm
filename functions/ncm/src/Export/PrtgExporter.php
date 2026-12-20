<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Export;

use PhpIpam\Ncm\NcmException;
use PhpIpam\Ncm\Transport\CurlHttpClient;
use PhpIpam\Ncm\Transport\HttpClient;

/**
 * Example exporter: creates the device in PRTG by cloning a template device
 * (HTTP API duplicateobject.htm), then resumes it. Devices whose IP already
 * exists in PRTG are left alone.
 *
 * Options: url, apitoken, group_id (target group), template_id (default template),
 * templates (module id => template id, optional), verify_tls (default true).
 */
final class PrtgExporter implements Exporter
{
    /** @param array<string, int> $templates module id => template device id */
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $url,
        #[\SensitiveParameter] private readonly string $apiToken,
        private readonly int $groupId,
        private readonly ?int $templateId = null,
        private readonly array $templates = [],
    ) {}

    /** @param array<string, mixed> $o */
    public static function fromConfig(array $o): self
    {
        foreach (['url', 'apitoken', 'group_id'] as $required) {
            if (empty($o[$required])) {
                throw new NcmException("PRTG exporter: option '$required' missing");
            }
        }

        return new self(
            new CurlHttpClient(($o['verify_tls'] ?? true) !== false),
            rtrim((string) $o['url'], '/'),
            (string) $o['apitoken'],
            (int) $o['group_id'],
            isset($o['template_id']) ? (int) $o['template_id'] : null,
            array_map('intval', (array) ($o['templates'] ?? [])),
        );
    }

    public function name(): string
    {
        return 'PRTG';
    }

    public function export(ExportDevice $device): ExportResult
    {
        $template = $this->templates[$device->moduleId] ?? $this->templateId;
        if ($template === null) {
            return new ExportResult(ExportResult::SKIPPED, "no PRTG template for module {$device->moduleId}");
        }

        try {
            $existing = $this->get('/api/table.json', ['content' => 'devices', 'columns' => 'objid,host', 'filter_host' => $device->ip, 'count' => 1]);
            if ($existing->status !== 200) {
                return new ExportResult(ExportResult::FAILED, "device lookup returned HTTP {$existing->status}");
            }
            $list = json_decode($existing->body, true);
            if (! is_array($list) || ! isset($list['devices']) || ! is_array($list['devices'])) {
                return new ExportResult(ExportResult::FAILED, 'unexpected answer to the device lookup');
            }
            if ($list['devices'] !== []) {
                return new ExportResult(ExportResult::EXISTS, 'already in PRTG (object '.(int) ($list['devices'][0]['objid'] ?? 0).')');
            }

            $name = $device->hostname !== '' ? $device->hostname : $device->ip;
            $dup = $this->get('/api/duplicateobject.htm', ['id' => $template, 'name' => $name, 'host' => $device->ip, 'targetid' => $this->groupId]);
            $location = $dup->header('location')[0] ?? '';
            if (! in_array($dup->status, [200, 302], true) || ! preg_match('/[?&]id=(\d+)/', $location, $m)) {
                return new ExportResult(ExportResult::FAILED, "cloning the template failed (HTTP {$dup->status})");
            }
            $newId = (int) $m[1];

            // clones start paused
            $resume = $this->get('/api/pause.htm', ['id' => $newId, 'action' => 1]);
            if ($resume->status >= 400) {
                return new ExportResult(ExportResult::CREATED, "created as object $newId, but resuming failed (HTTP {$resume->status})");
            }

            return new ExportResult(ExportResult::CREATED, "created as object $newId");
        } catch (\RuntimeException $e) {
            // never show the token
            return new ExportResult(ExportResult::FAILED, str_replace(rawurlencode($this->apiToken), '***', $e->getMessage()));
        }
    }

    /** @param array<string, scalar> $query */
    private function get(string $path, array $query): \PhpIpam\Ncm\Transport\HttpResponse
    {
        $query['apitoken'] = $this->apiToken;

        return $this->http->request('GET', $this->url.$path.'?'.http_build_query($query));
    }
}
