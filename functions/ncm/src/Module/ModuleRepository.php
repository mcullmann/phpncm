<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Module;

use PhpIpam\Ncm\Catalog\Catalog;
use PhpIpam\Ncm\DeviceContext;
use PhpIpam\Ncm\NcmException;

/**
 * All usable modules. Broken module files are skipped and reported in errors(),
 * so one bad community module cannot break the others.
 * Later directories override modules with the same id (e.g. a local directory
 * that survives upgrades).
 */
final class ModuleRepository
{
    /** @var array<string, Module> */
    private array $modules = [];

    /** @var array<string, string> file => error */
    private array $errors = [];

    /** @param list<string> $directories */
    public static function fromDirectories(Catalog $catalog, array $directories): self
    {
        $repo = new self;
        $loader = new ModuleLoader($catalog);
        foreach ($directories as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            $files = glob(rtrim($dir, '/').'/*.xml') ?: [];
            sort($files);
            foreach ($files as $file) {
                try {
                    $repo->add($loader->load($file));
                } catch (NcmException $e) {
                    $repo->errors[$file] = $e->getMessage();
                }
            }
        }

        return $repo;
    }

    public function add(Module $module): void
    {
        $this->modules[$module->id] = $module;
    }

    public function get(string $id): Module
    {
        return $this->modules[$id] ?? throw new NcmException("Unknown module '$id'");
    }

    public function has(string $id): bool
    {
        return isset($this->modules[$id]);
    }

    /** @return array<string, Module> */
    public function all(): array
    {
        return $this->modules;
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Finds the module for a device from two standard SNMP values
     * (SNMPv2-MIB::sysObjectID.0 and sysDescr.0). Needs no vendor MIB.
     */
    public function identify(string $sysObjectId, string $sysDescr): ?DeviceContext
    {
        foreach ($this->modules as $module) {
            $id = $module->identification;
            if ($id->matches($sysObjectId, $sysDescr)) {
                return new DeviceContext(
                    moduleId: $module->id,
                    firmware: $id->firmware($sysDescr),
                    model: $id->model($sysDescr),
                    features: $id->features($sysDescr),
                );
            }
        }

        return null;
    }
}
