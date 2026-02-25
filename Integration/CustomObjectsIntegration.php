<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Integration;

use Mautic\IntegrationsBundle\Integration\BasicIntegration;
use Mautic\IntegrationsBundle\Integration\ConfigurationTrait;
use Mautic\IntegrationsBundle\Integration\DefaultConfigFormTrait;
use Mautic\IntegrationsBundle\Integration\Interfaces\BasicInterface;
use Mautic\IntegrationsBundle\Integration\Interfaces\ConfigFormInterface;
use Mautic\IntegrationsBundle\Integration\Interfaces\ConfigFormNotesInterface;
use MauticPlugin\CustomObjectsBundle\Integration\TornDigitalConfigNotesTrait;

/**
 * Basic Integration registration for Custom Objects.
 *
 * Makes the plugin visible in Settings > Plugins.
 * Configuration is handled via ConfigBundle (Settings > Configuration).
 */
class CustomObjectsIntegration extends BasicIntegration implements BasicInterface, ConfigFormInterface, ConfigFormNotesInterface
{
    use ConfigurationTrait;
    use DefaultConfigFormTrait;
    use TornDigitalConfigNotesTrait;

    public const NAME = 'CustomObjects';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getDisplayName(): string
    {
        return 'Custom Objects';
    }

    public function getIcon(): string
    {
        return 'ri-stack-line';
    }
}
