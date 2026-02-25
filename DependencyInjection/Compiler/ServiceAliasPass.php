<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Registers service aliases for Mautic core services that were removed in Mautic 7.
 *
 * In Mautic 7, many services moved from named service IDs (e.g. 'mautic.helper.export')
 * to autowired FQCN service IDs (e.g. 'Mautic\CoreBundle\Helper\ExportHelper').
 * Mautic's plugin config.php loader only resolves named service IDs as service references,
 * not FQCN strings. This compiler pass bridges that gap by creating aliases.
 */
class ServiceAliasPass implements CompilerPassInterface
{
    /**
     * Map of old named service IDs to their FQCN equivalents.
     */
    private const ALIASES = [
        'mautic.helper.export' => \Mautic\CoreBundle\Helper\ExportHelper::class,
    ];

    public function process(ContainerBuilder $container): void
    {
        foreach (self::ALIASES as $alias => $fqcn) {
            // Only create alias if the named service doesn't already exist
            // but the FQCN service does
            if (!$container->hasAlias($alias)
                && !$container->hasDefinition($alias)
                && ($container->hasAlias($fqcn) || $container->hasDefinition($fqcn))
            ) {
                $container->setAlias($alias, $fqcn)->setPublic(true);
            }
        }
    }
}
