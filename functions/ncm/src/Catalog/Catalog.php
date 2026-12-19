<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Catalog;

use PhpIpam\Ncm\NcmException;
use PhpIpam\Ncm\Xml\XmlLoader;

/**
 * The central service catalog: the contract between the UI and the modules.
 * Each service and its typed parameters are defined once here, not per module.
 */
final class Catalog
{
    /** @var array<string, ServiceDefinition> */
    private array $services = [];

    /** @param iterable<ServiceDefinition> $services */
    public function __construct(iterable $services = [])
    {
        foreach ($services as $service) {
            if (isset($this->services[$service->id])) {
                throw new NcmException("Duplicate service '{$service->id}' in catalog");
            }
            $this->services[$service->id] = $service;
        }
    }

    public static function fromFile(string $file, ?string $xsd = null): self
    {
        $doc = XmlLoader::load($file, $xsd ?? dirname(__DIR__, 2).'/schema/catalog-1.xsd');
        $services = [];
        foreach (XmlLoader::children($doc->documentElement, 'service') as $el) {
            $params = [];
            foreach (XmlLoader::children($el, 'param') as $p) {
                $param = ParameterDefinition::fromXml($p);
                $params[$param->name] = $param;
            }
            $services[] = new ServiceDefinition(
                id: $el->getAttribute('id'),
                label: $el->getAttribute('label'),
                kind: $el->getAttribute('kind') ?: 'config',
                parameters: $params,
                description: $el->hasAttribute('description') ? $el->getAttribute('description') : null,
            );
        }

        return new self($services);
    }

    public function has(string $id): bool
    {
        return isset($this->services[$id]);
    }

    public function get(string $id): ServiceDefinition
    {
        return $this->services[$id] ?? throw new NcmException("Unknown service '$id'");
    }

    /** @return array<string, ServiceDefinition> */
    public function all(): array
    {
        return $this->services;
    }
}
