<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers repository services with Doctrine's ContainerRepositoryFactory.
 *
 * Problem: Mautic plugins register repositories with named service IDs (e.g.
 * 'custom_object.repository') in config.php. But Doctrine's ContainerRepositoryFactory
 * looks up repositories by their FQCN (e.g. 'MauticPlugin\...\CustomObjectRepository')
 * in a service locator. The service locator is built by Doctrine's ServiceRepositoryCompilerPass
 * using tagged service IDs as keys - NOT FQCN.
 *
 * Solution: After Doctrine's pass builds the locator, we rebuild it with both the
 * original entries AND FQCN-keyed entries pointing to our repository services.
 */
class RepositoryServiceTagPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $repositories = [
            'custom_field.repository',
            'custom_item.repository',
            'custom_object.repository',
            'custom_item.xref.contact.repository',
            'custom_item.xref.custom_item.repository',
        ];

        foreach ($repositories as $serviceId) {
            if ($container->hasDefinition($serviceId)) {
                $definition = $container->getDefinition($serviceId);

                // Tag for Doctrine's ServiceRepositoryCompilerPass
                $definition->addTag('doctrine.repository_service');

                // Create FQCN alias for general container access
                $fqcn = $definition->getClass();
                if ($fqcn && !$container->hasAlias($fqcn) && !$container->hasDefinition($fqcn)) {
                    $container->setAlias($fqcn, $serviceId)->setPublic(true);
                }
            }
        }

        // Rebuild Doctrine's repository service locator to include FQCN keys.
        // Doctrine's ServiceRepositoryCompilerPass creates a locator keyed by service ID,
        // but ContainerRepositoryFactory looks up repos by FQCN. We need both keys.
        if ($container->hasDefinition('doctrine.orm.container_repository_factory')) {
            $allTagged = $container->findTaggedServiceIds('doctrine.repository_service');
            $refs = [];

            foreach (array_keys($allTagged) as $id) {
                // Keep the original service ID key
                $refs[$id] = new Reference($id);

                // Also add FQCN key for our plugin repositories
                if ($container->hasDefinition($id)) {
                    $class = $container->getDefinition($id)->getClass();
                    if ($class) {
                        $refs[$class] = new Reference($id);
                    }
                }
            }

            $locatorRef = ServiceLocatorTagPass::register($container, $refs);
            $container->getDefinition('doctrine.orm.container_repository_factory')
                ->replaceArgument(0, $locatorRef);
        }
    }
}
