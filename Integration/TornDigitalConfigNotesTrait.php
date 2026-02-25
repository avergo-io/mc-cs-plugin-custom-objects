<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Integration;

use Mautic\IntegrationsBundle\DTO\Note;

/**
 * Shared trait for all Torn Digital plugin integrations.
 *
 * Implements ConfigFormNotesInterface methods to show branding
 * in the "Enabled/Auth" tab of the config modal on /s/plugins.
 */
trait TornDigitalConfigNotesTrait
{
    public function getAuthorizationNote(): ?Note
    {
        return new Note(
            'Built & maintained by <a href="https://torndigital.com/?utm_source=mautic-plugins" target="_blank" rel="noopener noreferrer">the team at Torn Digital</a>',
            Note::TYPE_INFO
        );
    }

    public function getFeaturesNote(): ?Note
    {
        return null;
    }

    public function getFieldMappingNote(): ?Note
    {
        return null;
    }
}
