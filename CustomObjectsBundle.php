<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle;

use Doctrine\DBAL\Schema\Schema;
use Mautic\CoreBundle\Factory\MauticFactory;
use Mautic\IntegrationsBundle\Bundle\AbstractPluginBundle;
use MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler\ControllerContainerPass;
use MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler\CustomFieldTypePass;
use MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler\RepositoryServiceTagPass;
use MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler\ServiceAliasPass;
use MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler\SessionProviderExcludePass;
use MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler\TwigNamespacePass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class CustomObjectsBundle extends AbstractPluginBundle
{
    /**
     * {@inheritdoc}
     */
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new ServiceAliasPass());
        $container->addCompilerPass(new CustomFieldTypePass());
        $container->addCompilerPass(new SessionProviderExcludePass());
        $container->addCompilerPass(new RepositoryServiceTagPass());
        
        // Register @MauticCustomObjects Twig namespace
        // This bridges the gap between the bundle name (CustomObjectsBundle -> @CustomObjects)
        // and the namespace used in code (@MauticCustomObjects)
        $container->addCompilerPass(new TwigNamespacePass());
        
        // Register ControllerContainerPass with TYPE_BEFORE_REMOVING priority
        // This ensures it runs AFTER Symfony's RegisterControllerArgumentLocatorsPass
        // which runs at TYPE_BEFORE_OPTIMIZATION
        $container->addCompilerPass(new ControllerContainerPass(), PassConfig::TYPE_BEFORE_REMOVING);
    }

    /**
     * In some rare cases it can happen that the plugin tables weren't created on plugin install.
     * Create them on plugin update if they are missing.
     */
    protected static function installAllTablesIfMissing(Schema $schema, string $tablePrefix, MauticFactory $factory, array $metadata = null): void
    {
        if (!$schema->hasTable($tablePrefix.'custom_object')) {
            self::installPluginSchema($metadata, $factory, null);
        }
    }
}
