<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler;

use MauticPlugin\CustomObjectsBundle\Provider\SessionProvider;
use MauticPlugin\CustomObjectsBundle\Report\ReportColumnsBuilder;
use MauticPlugin\CustomObjectsBundle\Serializer\ApiNormalizer;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Prevents specific classes from being auto-discovered and autowired.
 *
 * These classes should not be auto-registered:
 * - SessionProvider: Created only by SessionProviderFactory (value object)
 * - ReportColumnsBuilder: Created with CustomObject entity instance (value object)
 * - ApiNormalizer: Conditionally registered only if API Platform is available
 *
 * This pass removes them if Symfony's autodiscovery attempts to register them.
 */
class SessionProviderExcludePass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        // Remove classes that should not be auto-discovered
        $excludedClasses = [
            SessionProvider::class,
            ReportColumnsBuilder::class,
            ApiNormalizer::class,
        ];
        
        foreach ($excludedClasses as $class) {
            if ($container->hasDefinition($class)) {
                $container->removeDefinition($class);
            }
        }
    }
}
