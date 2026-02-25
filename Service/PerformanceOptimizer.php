<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Performance optimization service for Custom Objects token rendering.
 *
 * Features:
 * - Server-side result cache for Custom Object queries
 * - Batch query optimization (single DB round-trip for multiple tokens)
 * - Connection pooling awareness
 * - Query deduplication within a single email render
 */
class PerformanceOptimizer
{
    private Connection $connection;
    private ContentCache $contentCache;
    private LoggerInterface $logger;

    /** @var array<string, mixed> In-memory cache for current request */
    private array $requestCache = [];

    /** @var array<string, float> Query timing for performance monitoring */
    private array $queryTimings = [];

    /** @var int Cache TTL for server-side query results (seconds) */
    private int $resultCacheTtl;

    public function __construct(
        Connection $connection,
        ContentCache $contentCache,
        LoggerInterface $logger,
        int $resultCacheTtl = 300
    ) {
        $this->connection = $connection;
        $this->contentCache = $contentCache;
        $this->logger = $logger;
        $this->resultCacheTtl = $resultCacheTtl;
    }

    /**
     * Batch-fetch Custom Object items for multiple tokens in a single query.
     *
     * Instead of N queries for N tokens referencing the same object,
     * this fetches all items once and distributes results.
     *
     * @param int   $customObjectId The custom object ID
     * @param int   $contactId      The contact ID
     * @param int   $limit          Max items to fetch
     * @param string $order         Order direction
     *
     * @return array<int, array> Array of items with their field values
     */
    public function batchFetchItems(int $customObjectId, int $contactId, int $limit = 50, string $order = 'latest'): array
    {
        $cacheKey = "items_{$customObjectId}_{$contactId}_{$limit}_{$order}";

        // Check in-memory cache first (same request)
        if (isset($this->requestCache[$cacheKey])) {
            return $this->requestCache[$cacheKey];
        }

        // Check persistent cache
        $persistentKey = ContentCache::buildKey('perf', (string) $customObjectId, (string) $contactId, (string) $limit, $order);
        $cached = $this->contentCache->get($persistentKey, $this->resultCacheTtl);
        if (null !== $cached) {
            $data = json_decode($cached, true);
            if (is_array($data)) {
                $this->requestCache[$cacheKey] = $data;
                return $data;
            }
        }

        $startTime = microtime(true);

        $orderDir = 'latest' === $order ? 'DESC' : 'ASC';

        try {
            // Fetch items linked to this contact for this object
            $items = $this->connection->executeQuery(
                'SELECT ci.id, ci.name, ci.date_added, ci.date_modified
                 FROM custom_item ci
                 INNER JOIN custom_item_xref_contact xref ON xref.custom_item_id = ci.id
                 WHERE ci.custom_object_id = :objectId
                   AND xref.contact_id = :contactId
                   AND ci.is_published = 1
                 ORDER BY ci.date_added ' . $orderDir . '
                 LIMIT :limit',
                [
                    'objectId' => $customObjectId,
                    'contactId' => $contactId,
                    'limit' => $limit,
                ],
                [
                    'objectId' => \PDO::PARAM_INT,
                    'contactId' => \PDO::PARAM_INT,
                    'limit' => \PDO::PARAM_INT,
                ]
            )->fetchAllAssociative();

            if (empty($items)) {
                $this->requestCache[$cacheKey] = [];
                return [];
            }

            $itemIds = array_column($items, 'id');

            // Batch-fetch all field values in one query
            $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
            $fieldValues = $this->connection->executeQuery(
                "SELECT cfv.custom_item_id, cf.alias, cfv.value
                 FROM custom_field_value_varchar cfv
                 INNER JOIN custom_field cf ON cf.id = cfv.custom_field_id
                 WHERE cfv.custom_item_id IN ({$placeholders})
                 UNION ALL
                 SELECT cfv.custom_item_id, cf.alias, CAST(cfv.value AS CHAR) as value
                 FROM custom_field_value_int cfv
                 INNER JOIN custom_field cf ON cf.id = cfv.custom_field_id
                 WHERE cfv.custom_item_id IN ({$placeholders})
                 UNION ALL
                 SELECT cfv.custom_item_id, cf.alias, CAST(cfv.value AS CHAR) as value
                 FROM custom_field_value_text cfv
                 INNER JOIN custom_field cf ON cf.id = cfv.custom_field_id
                 WHERE cfv.custom_item_id IN ({$placeholders})
                 UNION ALL
                 SELECT cfv.custom_item_id, cf.alias, CAST(cfv.value AS CHAR) as value
                 FROM custom_field_value_date cfv
                 INNER JOIN custom_field cf ON cf.id = cfv.custom_field_id
                 WHERE cfv.custom_item_id IN ({$placeholders})
                 UNION ALL
                 SELECT cfv.custom_item_id, cf.alias, CAST(cfv.value AS CHAR) as value
                 FROM custom_field_value_datetime cfv
                 INNER JOIN custom_field cf ON cf.id = cfv.custom_field_id
                 WHERE cfv.custom_item_id IN ({$placeholders})
                 UNION ALL
                 SELECT cfv.custom_item_id, cf.alias, CAST(cfv.value AS CHAR) as value
                 FROM custom_field_value_option cfv
                 INNER JOIN custom_field cf ON cf.id = cfv.custom_field_id
                 WHERE cfv.custom_item_id IN ({$placeholders})",
                array_merge($itemIds, $itemIds, $itemIds, $itemIds, $itemIds, $itemIds)
            )->fetchAllAssociative();

            // Build result map
            $fieldsByItem = [];
            foreach ($fieldValues as $row) {
                $fieldsByItem[(int) $row['custom_item_id']][$row['alias']] = $row['value'];
            }

            $result = [];
            foreach ($items as $item) {
                $itemId = (int) $item['id'];
                $result[] = array_merge(
                    ['id' => $itemId, 'name' => $item['name']],
                    $fieldsByItem[$itemId] ?? []
                );
            }

            $elapsed = (microtime(true) - $startTime) * 1000;
            $this->queryTimings[$cacheKey] = $elapsed;

            if ($elapsed > 100) {
                $this->logger->warning('[CO Performance] Slow batch fetch: {ms}ms for object {obj} contact {contact}', [
                    'ms' => round($elapsed, 1),
                    'obj' => $customObjectId,
                    'contact' => $contactId,
                ]);
            }

            // Store in both caches
            $this->requestCache[$cacheKey] = $result;
            $this->contentCache->set($persistentKey, json_encode($result));

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error('[CO Performance] Batch fetch failed: {error}', [
                'error' => $e->getMessage(),
                'object_id' => $customObjectId,
                'contact_id' => $contactId,
            ]);
            return [];
        }
    }

    /**
     * Deduplicate field value lookups within a render cycle.
     *
     * @param int    $itemId    The custom item ID
     * @param string $fieldAlias The field alias
     * @return string|null The field value or null
     */
    public function getCachedFieldValue(int $itemId, string $fieldAlias): ?string
    {
        $key = "field_{$itemId}_{$fieldAlias}";
        return $this->requestCache[$key] ?? null;
    }

    /**
     * Store a field value in the request cache.
     */
    public function cacheFieldValue(int $itemId, string $fieldAlias, string $value): void
    {
        $key = "field_{$itemId}_{$fieldAlias}";
        $this->requestCache[$key] = $value;
    }

    /**
     * Get performance metrics for the current render cycle.
     *
     * @return array{queries: int, total_ms: float, slow_queries: int, cache_hits: int}
     */
    public function getMetrics(): array
    {
        $totalMs = array_sum($this->queryTimings);
        $slowQueries = count(array_filter($this->queryTimings, fn ($ms) => $ms > 100));

        return [
            'queries' => count($this->queryTimings),
            'total_ms' => round($totalMs, 1),
            'slow_queries' => $slowQueries,
            'cache_hits' => count(array_filter($this->requestCache, fn ($v) => null !== $v)),
        ];
    }

    /**
     * Clear the request-level cache (should be called between email renders).
     */
    public function resetRequestCache(): void
    {
        $this->requestCache = [];
        $this->queryTimings = [];
    }

    /**
     * Warm the persistent cache for a custom object.
     *
     * Useful for pre-heating cache before a large email campaign.
     */
    public function warmCache(int $customObjectId, array $contactIds, int $limit = 10): int
    {
        $warmed = 0;
        foreach ($contactIds as $contactId) {
            $this->batchFetchItems($customObjectId, (int) $contactId, $limit);
            ++$warmed;
            $this->resetRequestCache(); // Free memory between contacts
        }

        $this->logger->info('[CO Performance] Cache warmed for {count} contacts on object {obj}', [
            'count' => $warmed,
            'obj' => $customObjectId,
        ]);

        return $warmed;
    }
}
