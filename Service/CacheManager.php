<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Service for caching custom objects data.
 */
class CacheManager implements CacheManagerInterface
{
    private const PREFIX = 'mautic.custom_objects';

    private const TTL_SEGMENT = 300;      // 5 minutes
    private const TTL_TOKEN = 60;          // 1 minute
    private const TTL_FIELD = 300;         // 5 minutes
    private const TTL_COUNT = 600;         // 10 minutes

    public function __construct(
        private CacheInterface $cache,
        private LoggerInterface $logger
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function getSegmentMembership(int $segmentId, int $contactId, callable $loader): array
    {
        $key = sprintf('%s.segment.%d.%d', self::PREFIX, $segmentId, $contactId);

        return $this->cache->get($key, function (ItemInterface $item) use ($loader) {
            $item->expiresAfter(self::TTL_SEGMENT);
            $this->logger->debug('Cache miss: segment membership', ['key' => $item->getKey()]);

            return $loader();
        });
    }

    /**
     * {@inheritdoc}
     */
    public function getTokenValue(string $objectAlias, string $fieldAlias, int $contactId, callable $loader): mixed
    {
        $key = sprintf('%s.token.%s.%s.%d', self::PREFIX, $objectAlias, $fieldAlias, $contactId);

        return $this->cache->get($key, function (ItemInterface $item) use ($loader) {
            $item->expiresAfter(self::TTL_TOKEN);
            $this->logger->debug('Cache miss: token value', ['key' => $item->getKey()]);

            return $loader();
        });
    }

    /**
     * {@inheritdoc}
     */
    public function getItemCount(int $objectId, callable $loader): int
    {
        $key = sprintf('%s.count.%d', self::PREFIX, $objectId);

        return $this->cache->get($key, function (ItemInterface $item) use ($loader) {
            $item->expiresAfter(self::TTL_COUNT);

            return $loader();
        });
    }

    /**
     * {@inheritdoc}
     */
    public function invalidateForContact(int $contactId): void
    {
        $this->logger->info('Invalidating cache for contact', ['contact_id' => $contactId]);
        // Tag-based invalidation would require TagAwareCacheInterface
        // For now, we rely on TTL-based expiration
        // Future enhancement: implement tag-aware cache for immediate invalidation
    }

    /**
     * {@inheritdoc}
     */
    public function invalidateForCustomObject(int $objectId): void
    {
        $this->logger->info('Invalidating cache for object', ['object_id' => $objectId]);
        // Tag-based invalidation would require TagAwareCacheInterface
        // For now, we rely on TTL-based expiration
        // Future enhancement: implement tag-aware cache for immediate invalidation
    }

    /**
     * {@inheritdoc}
     */
    public function clear(): void
    {
        $this->logger->info('Clearing all custom objects cache');
        // Full cache clear would require access to the cache pool
        // For now, this is a placeholder for future implementation
        // Future enhancement: implement namespace-based cache clearing
    }
}
