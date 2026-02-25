<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Registers the @MauticCustomObjects Twig namespace.
 *
 * This is necessary because:
 * - Bundle class is named CustomObjectsBundle
 * - Mautic's SystemThemeTemplatePathPass normalizes this to @CustomObjects namespace
 * - But all code references use @MauticCustomObjects (50+ occurrences)
 *
 * This pass manually registers @MauticCustomObjects to bridge the gap without
 * requiring 50+ file changes across controllers, event listeners, and tests.
 */
class TwigNamespacePass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('twig.loader.native_filesystem')) {
            return;
        }

        $twigLoaderDefinition = $container->getDefinition('twig.loader.native_filesystem');

        // Register @MauticCustomObjects namespace pointing to Resources/views
        // dirname(__DIR__, 2) goes from Compiler/ up two levels to CustomObjectsBundle/
        $viewsPath = dirname(__DIR__, 2).'/Resources/views';
        $twigLoaderDefinition->addMethodCall('addPath', [$viewsPath, 'MauticCustomObjects']);
    }
}
