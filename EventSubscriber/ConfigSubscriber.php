<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventSubscriber;

use Mautic\ConfigBundle\ConfigEvents;
use Mautic\ConfigBundle\Event\ConfigBuilderEvent;
use MauticPlugin\CustomObjectsBundle\Form\Type\ConfigType;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Registers Custom Objects configuration in Mautic's Configuration page.
 * Settings appear at: Settings > Configuration > Custom Objects tab.
 */
class ConfigSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            ConfigEvents::CONFIG_ON_GENERATE => ['onConfigGenerate', 0],
        ];
    }

    public function onConfigGenerate(ConfigBuilderEvent $event): void
    {
        $event->addForm([
            'bundle'     => 'CustomObjectsBundle',
            'formType'   => ConfigType::class,
            'formAlias'  => 'customobjects',
            'formLabel'  => 'mautic.custom.objects.config.tab',
            'parameters' => $event->getParametersFromConfig('CustomObjectsBundle'),
        ]);
    }
}
