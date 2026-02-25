<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Model;

use Doctrine\ORM\EntityManagerInterface;
use MauticPlugin\CustomObjectsBundle\DTO\TableConfig;
use MauticPlugin\CustomObjectsBundle\Entity\DataFeed;
use MauticPlugin\CustomObjectsBundle\Entity\DataFeedRepository;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Service\SecureHttpClient;
use Psr\Log\LoggerInterface;

/**
 * Model for managing DataFeed entities and their cached item data.
 *
 * Supports two storage strategies:
 * 1. JSON blob (cachedData on DataFeed entity) — simple, works always
 * 2. Normalized rows (custom_data_feed_item table) — enables SQL-level
 *    WHERE filtering for feeds with 1,000+ items
 *
 * The model auto-detects which strategy is available and uses SQL filtering
 * when the items table exists, falling back to PHP filtering otherwise.
 */
class DataFeedModel
{
    private DataFeedRepository $repository;
    private SecureHttpClient $httpClient;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;
    private ?bool $hasItemsTable = null;

    public function __construct(
        DataFeedRepository $repository,
        SecureHttpClient $httpClient,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger
    ) {
        $this->repository    = $repository;
        $this->httpClient    = $httpClient;
        $this->entityManager = $entityManager;
        $this->logger        = $logger;
    }

    /**
     * Get a DataFeed entity by ID, or a new instance if null.
     *
     * @param int|null $id The entity ID to look up.
     *
     * @return DataFeed|null The entity or null if not found.
     */
    public function getEntity(?int $id = null): ?DataFeed
    {
        if (null === $id) {
            return new DataFeed();
        }

        return $this->repository->find($id);
    }

    /**
     * Find a published DataFeed by its unique alias.
     *
     * @param string $alias The feed alias.
     *
     * @return DataFeed|null The feed or null.
     */
    public function fetchByAlias(string $alias): ?DataFeed
    {
        return $this->repository->findByAlias($alias);
    }

    /**
     * Find all published feeds that are due for a data refresh.
     *
     * @return DataFeed[] Feeds needing refresh.
     */
    public function findDueForRefresh(): array
    {
        return $this->repository->findDueForRefresh();
    }

    /**
     * Fetch a DataFeed by ID, throwing NotFoundException if not found.
     *
     * @throws NotFoundException
     */
    public function fetchEntity(int $id): DataFeed
    {
        $entity = $this->repository->find($id);
        if (null === $entity) {
            throw new NotFoundException("DataFeed #{$id} not found.");
        }

        return $entity;
    }

    /**
     * Find all published feeds, ordered by name.
     *
     * @return DataFeed[]
     */
    public function findAllPublished(): array
    {
        return $this->repository->findAllPublished();
    }

    /**
     * Save (create or update) a DataFeed entity.
     */
    public function save(DataFeed $entity): void
    {
        $this->entityManager->persist($entity);
        $this->entityManager->flush();
    }

    /**
     * Delete a DataFeed entity and its associated items.
     */
    public function delete(DataFeed $entity): void
    {
        $feedId = $entity->getId();

        // Clean up normalized items first
        if (null !== $feedId && $this->isItemsTableAvailable()) {
            $this->repository->deleteItemsForFeed($feedId);
        }

        $this->entityManager->remove($entity);
        $this->entityManager->flush();
    }

    /**
     * Generate a unique URL-safe alias from a name.
     */
    public function generateAlias(string $name): string
    {
        $alias = strtolower(trim($name));
        $alias = preg_replace('/[^a-z0-9]+/', '-', $alias);
        $alias = trim($alias, '-');

        if ('' === $alias) {
            $alias = 'feed-' . time();
        }

        // Check uniqueness
        $baseAlias = $alias;
        $counter   = 1;
        while (null !== $this->repository->findOneBy(['alias' => $alias])) {
            $alias = $baseAlias . '-' . $counter;
            ++$counter;
        }

        return $alias;
    }

    /**
     * Get paginated feed data for the admin list.
     *
     * @return DataFeed[]
     */
    public function getTableData(TableConfig $tableConfig): array
    {
        return $this->repository->getTableData($tableConfig);
    }

    /**
     * Get total feed count for admin list pagination.
     */
    public function getCountForTable(TableConfig $tableConfig): int
    {
        return $this->repository->getCount($tableConfig);
    }

    /**
     * Fetch fresh data from the feed URL, parse it, and store in both
     * the JSON cache and the normalized items table (if available).
     *
     * @param DataFeed $feed The feed to refresh.
     *
     * @return bool True if refresh succeeded.
     */
    public function refreshFeed(DataFeed $feed): bool
    {
        $url = $feed->getUrl();

        try {
            $raw = $this->httpClient->fetch($url, 10);
        } catch (\RuntimeException $e) {
            $this->logger->error('DataFeedModel: SSRF blocked for feed "{name}": {error}', [
                'name'  => $feed->getName(),
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if ('' === $raw) {
            $this->logger->warning('DataFeedModel: Empty response for feed "{name}"', [
                'name' => $feed->getName(),
            ]);

            return false;
        }

        $decoded = json_decode($raw, true);
        if (JSON_ERROR_NONE !== json_last_error()) {
            $this->logger->warning('DataFeedModel: Invalid JSON for feed "{name}": {error}', [
                'name'  => $feed->getName(),
                'error' => json_last_error_msg(),
            ]);

            return false;
        }

        // Apply field mapping if configured
        $data = $this->applyFieldMapping($decoded, $feed->getFieldMapping());

        // Store in JSON cache (always — backwards compatible)
        $feed->setCachedData($data);
        $feed->setLastFetched(new \DateTimeImmutable());

        $this->entityManager->persist($feed);
        $this->entityManager->flush();

        // Also populate normalized items table for SQL-level filtering
        if (null !== $feed->getId() && $this->isItemsTableAvailable()) {
            $items = $this->extractItemsFromData($data);
            if (!empty($items)) {
                $this->repository->deleteItemsForFeed($feed->getId());
                $this->repository->insertItems($feed->getId(), $items);
                $this->logger->debug('DataFeedModel: Stored {count} normalized items for feed "{name}"', [
                    'count' => count($items),
                    'name'  => $feed->getName(),
                ]);
            }
        }

        return true;
    }

    /**
     * Get items from a feed with optional limit and WHERE filters.
     *
     * Automatically uses SQL-level filtering when the normalized items table
     * exists and the feed has a valid ID. Falls back to PHP-level filtering
     * on the cached JSON blob otherwise.
     *
     * @param DataFeed                                            $feed  The feed to query.
     * @param int                                                 $limit Maximum items to return.
     * @param array<int, array{field:string, op:string, value:string}> $where Filter conditions.
     * @param string                                              $order Sort: 'latest' or 'oldest'.
     *
     * @return array<int, array<string, mixed>> Filtered item data arrays.
     */
    public function getItems(DataFeed $feed, int $limit = 10, array $where = [], string $order = 'latest'): array
    {
        // Strategy 1: SQL-level filtering via normalized items table
        if (null !== $feed->getId() && $this->isItemsTableAvailable()) {
            $sqlItems = $this->repository->findItemsBySql($feed->getId(), $limit, $where, $order);
            if (!empty($sqlItems)) {
                return $sqlItems;
            }
            // If SQL returned empty but feed has cachedData, fall through to PHP
            // (items table might not be populated yet)
        }

        // Strategy 2: PHP-level filtering on cached JSON (fallback)
        return $this->getItemsFromCache($feed, $limit, $where);
    }

    /**
     * Get items from the cached JSON data with PHP-level filtering.
     *
     * @param DataFeed                                            $feed  The feed.
     * @param int                                                 $limit Maximum items.
     * @param array<int, array{field:string, op:string, value:string}> $where Conditions.
     *
     * @return array<int, array<string, mixed>> Filtered items.
     */
    private function getItemsFromCache(DataFeed $feed, int $limit, array $where): array
    {
        $data = $feed->getCachedData();
        if (empty($data)) {
            return [];
        }

        $items = $this->extractItemsFromData($data);

        // Apply where filters in PHP
        if (!empty($where)) {
            $items = $this->applyWhereFilters($items, $where);
        }

        return array_slice($items, 0, $limit);
    }

    /**
     * Extract a flat list of items from a JSON data structure.
     *
     * Handles common API response formats: {data: [...]}, {items: [...]},
     * {results: [...]}, plain arrays, or single objects.
     *
     * @param array<string, mixed> $data The raw JSON data.
     *
     * @return array<int, array<string, mixed>> Flat list of items.
     */
    private function extractItemsFromData(array $data): array
    {
        if (isset($data['data']) && is_array($data['data'])) {
            return $data['data'];
        }
        if (isset($data['items']) && is_array($data['items'])) {
            return $data['items'];
        }
        if (isset($data['results']) && is_array($data['results'])) {
            return $data['results'];
        }
        if (array_is_list($data)) {
            return $data;
        }

        // Single object, wrap in array
        return [$data];
    }

    /**
     * Apply field mapping to raw API response data.
     *
     * @param array<string, mixed> $data    The raw data.
     * @param array<string, mixed> $mapping The field mapping config.
     *
     * @return array<string, mixed> Mapped data.
     */
    private function applyFieldMapping(array $data, array $mapping): array
    {
        if (empty($mapping)) {
            return $data;
        }

        // If mapping has a 'root' key, navigate to it first
        if (isset($mapping['root']) && is_string($mapping['root'])) {
            $keys = explode('.', $mapping['root']);
            foreach ($keys as $key) {
                if (isset($data[$key]) && is_array($data[$key])) {
                    $data = $data[$key];
                }
            }
        }

        // If mapping has 'fields' key, only keep mapped fields
        if (isset($mapping['fields']) && is_array($mapping['fields'])) {
            $fieldMap = $mapping['fields'];
            if (array_is_list($data)) {
                $data = array_map(function ($item) use ($fieldMap) {
                    $mapped = [];
                    foreach ($fieldMap as $sourceKey => $targetAlias) {
                        $mapped[$targetAlias] = $item[$sourceKey] ?? null;
                    }

                    return $mapped;
                }, $data);
            }
        }

        return $data;
    }

    /**
     * Apply WHERE filters to items in PHP.
     *
     * Supports operators: eq, neq, gt, gte, lt, lte, like.
     *
     * @param array<int, array<string, mixed>>                         $items Items to filter.
     * @param array<int, array{field:string, op:string, value:string}> $where Filter conditions.
     *
     * @return array<int, array<string, mixed>> Filtered items (re-indexed).
     */
    private function applyWhereFilters(array $items, array $where): array
    {
        return array_values(array_filter($items, function ($item) use ($where) {
            foreach ($where as $condition) {
                if (!isset($condition['field'], $condition['op'], $condition['value'])) {
                    continue;
                }
                $field = $condition['field'];
                $val   = $item[$field] ?? null;
                $cmp   = $condition['value'];

                $match = match ($condition['op']) {
                    'eq'   => $val == $cmp,
                    'neq'  => $val != $cmp,
                    'gt'   => $val > $cmp,
                    'gte'  => $val >= $cmp,
                    'lt'   => $val < $cmp,
                    'lte'  => $val <= $cmp,
                    'like' => is_string($val) && str_contains(strtolower($val), strtolower($cmp)),
                    default => true,
                };

                if (!$match) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Check if the normalized items table is available (migration has run).
     *
     * Result is cached for the duration of the request.
     *
     * @return bool True if SQL-level item filtering is available.
     */
    private function isItemsTableAvailable(): bool
    {
        if (null === $this->hasItemsTable) {
            $this->hasItemsTable = $this->repository->hasItemsTable();
        }

        return $this->hasItemsTable;
    }
}
