<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Configures container and Twig injection for plugin controllers.
 *
 * Problem: Plugin controllers registered via config.php get the full service_container
 * injected via setContainer(). In Symfony 6.4+, the 'twig' service is private, so
 * AbstractController::render() fails with "Twig Bundle is not available".
 *
 * Solution:
 * - CustomObjectsBaseController subclasses: inject full container + Twig via setTwig().
 *   These override delegateView() to render Twig directly.
 * - AbstractFormController/JsonController subclasses: keep the full container but ensure
 *   'twig' is accessible by making it public.
 *
 * @see plans/HOTFIX-5-8_DELEGATEVIEW_FIX_SPEC.md
 */
class ControllerContainerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        // Make 'twig' accessible from the full service container.
        // Plugin controllers receive @service_container (not a service locator) via
        // config.php methodCalls. AbstractController::render() checks $container->has('twig')
        // which returns false for private services. Making it public fixes this.
        if ($container->hasDefinition('twig')) {
            $container->getDefinition('twig')->setPublic(true);
        } elseif ($container->hasAlias('twig')) {
            $container->getAlias('twig')->setPublic(true);
        }

        // All controller service IDs from config.php
        $controllers = [
            // Custom Fields
            'custom_field.form_controller',
            'custom_field.save_controller',
            // Custom Items
            'custom_item.list_controller',
            'custom_item.view_controller',
            'custom_item.form_controller',
            'custom_item.save_controller',
            'custom_item.delete_controller',
            'custom_item.batch_delete_controller',
            'custom_item.cancel_controller',
            'custom_item.lookup_controller',
            'custom_item.link_controller',
            'custom_item.link_form_controller',
            'custom_item.unlink_controller',
            'custom_item.contact_list_controller',
            'custom_item.export_controller',
            // Custom Objects
            'custom_object.list_controller',
            'custom_object.view_controller',
            'custom_object.form_controller',
            'custom_object.save_controller',
            'custom_object.delete_controller',
            'custom_object.cancel_controller',
            // GrapesJS API
            'custom_objects.grapesjs_api.object_list_controller',
            'custom_objects.grapesjs_api.field_list_controller',
            'custom_objects.grapesjs_api.token_preview_controller',
            'custom_objects.grapesjs_api.token_validation_controller',
            'custom_objects.grapesjs_api.item_count_controller',
            'custom_objects.grapesjs_api.contact_search_controller',
        ];

        foreach ($controllers as $serviceId) {
            if ($container->hasDefinition($serviceId)) {
                $definition = $container->getDefinition($serviceId);
                $class = $definition->getClass();

                // Only CustomObjectsBaseController subclasses need special handling.
                // They define setTwig() and use a custom delegateView() that renders
                // Twig directly instead of going through AbstractController::render().
                if ($class && class_exists($class) && method_exists($class, 'setTwig')) {
                    $definition->removeMethodCall('setContainer');
                    $definition->removeMethodCall('setTwig');
                    $definition->addMethodCall('setContainer', [new Reference('service_container')]);
                    $definition->addMethodCall('setTwig', [new Reference('twig')]);
                }
                // Other controllers (AbstractFormController, JsonController subclasses)
                // keep their config.php setContainer(@service_container) as-is.
                // The 'twig' service is now public (above), so render() works.
            }
        }
    }
}
