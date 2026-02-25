<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

/**
 * Interface for caching custom objects data.
 */
interface CacheManagerInterface
{
    /**
     * Get cached segment membership for a contact.
     *
     * @param int      $segmentId Segment ID
     * @param int      $contactId Contact ID
     * @param callable $loader    Callback to load data if cache miss
     *
     * @return array<string, mixed> Segment membership data
     */
    public function getSegmentMembership(int $segmentId, int $contactId, callable $loader): array;

    /**
     * Get cached token value for a contact.
     *
     * @param string   $objectAlias Object alias
     * @param string   $fieldAlias  Field alias
     * @param int      $contactId   Contact ID
     * @param callable $loader      Callback to load data if cache miss
     *
     * @return mixed Token value
     */
    public function getTokenValue(string $objectAlias, string $fieldAlias, int $contactId, callable $loader): mixed;

    /**
     * Get cached item count for a custom object.
     *
     * @param int      $objectId Object ID
     * @param callable $loader   Callback to load data if cache miss
     *
     * @return int Item count
     */
    public function getItemCount(int $objectId, callable $loader): int;

    /**
     * Invalidate cache for a specific contact.
     *
     * @param int $contactId Contact ID
     */
    public function invalidateForContact(int $contactId): void;

    /**
     * Invalidate cache for a specific custom object.
     *
     * @param int $objectId Custom Object ID
     */
    public function invalidateForCustomObject(int $objectId): void;

    /**
     * Clear all custom objects cache.
     */
    public function clear(): void;
}
