<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Provider;

/**
 * Permission provider for Data Feed entities.
 * Reuses the Custom Objects permission base since data feeds are part of the CO system.
 */
class DataFeedPermissionProvider extends AbstractPermissionProvider
{
    public const BASE = 'custom_objects:custom_objects:';
}
