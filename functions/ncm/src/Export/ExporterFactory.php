<?php

declare(strict_types=1);

namespace PhpIpam\Ncm\Export;

use PhpIpam\Ncm\NcmException;

/**
 * Builds exporters from configuration, e.g. config.php:
 *
 *   $ncm['exporters'] = [
 *       'prtg' => ['class' => PrtgExporter::class, 'url' => 'https://prtg.example.org', ...],
 *   ];
 *
 * A class needs a static fromConfig(array $options): self.
 */
final class ExporterFactory
{
    /**
     * @param array<string, array<string, mixed>> $config
     * @return array<string, Exporter>
     */
    public static function fromConfig(array $config): array
    {
        $out = [];
        foreach ($config as $key => $options) {
            $class = $options['class'] ?? null;
            if (! is_string($class) || ! class_exists($class) || ! is_subclass_of($class, Exporter::class) || ! method_exists($class, 'fromConfig')) {
                throw new NcmException("Exporter '$key': class missing or not an Exporter");
            }
            $out[(string) $key] = $class::fromConfig($options);
        }

        return $out;
    }
}
