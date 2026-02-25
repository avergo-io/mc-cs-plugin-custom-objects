<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Entity;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Repository for DataFeed entities.
 *
 * Provides both ORM-level queries for feed management and DBAL-level
 * queries for high-performance item retrieval with SQL WHERE filtering.
 */
class DataFeedRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DataFeed::class);
    }

    /**
     * @return string The table alias used in DQL queries.
     */
    public function getTableAlias(): string
    {
        return DataFeed::TABLE_ALIAS;
    }

    /**
     * Find a published DataFeed by its unique alias.
     *
     * @param string $alias The feed alias to look up.
     *
     * @return DataFeed|null The feed entity or null if not found/unpublished.
     */
    public function findByAlias(string $alias): ?DataFeed
    {
        return $this->findOneBy(['alias' => $alias, 'isPublished' => true]);
    }

    /**
     * Find all published feeds that are due for a data refresh.
     *
     * Uses DQL to filter published feeds, then PHP to check refresh timing
     * (since interval arithmetic varies by DB platform).
     *
     * @return DataFeed[] Feeds needing refresh.
     */
    public function findDueForRefresh(): array
    {
        $qb = $this->createQueryBuilder('df');
        $qb->where('df.isPublished = :published')
            ->setParameter('published', true);

        $feeds = $qb->getQuery()->getResult();

        return array_filter($feeds, fn (DataFeed $feed) => $feed->isDueForRefresh());
    }

    /**
     * Retrieve items from the normalized item table with SQL-level WHERE filtering.
     *
     * This avoids loading the entire cached_data JSON blob into PHP memory,
     * which is critical for feeds with 1,000+ items.
     *
     * @param int                              $feedId    The parent feed ID.
     * @param int                              $limit     Maximum items to return.
     * @param array<array{field:string, op:string, value:string}> $where     Filter conditions.
     * @param string                           $order     Sort direction: 'latest' or 'oldest'.
     *
     * @return array<int, array<string, mixed>> Filtered item data arrays.
     */
    public function findItemsBySql(int $feedId, int $limit = 10, array $where = [], string $order = 'latest'): array
    {
        $conn = $this->getEntityManager()->getConnection();
        $qb = $conn->createQueryBuilder();

        $qb->select('dfi.item_data')
            ->from(DataFeedItem::TABLE_NAME, 'dfi')
            ->where('dfi.feed_id = :feedId')
            ->setParameter('feedId', $feedId)
            ->setMaxResults($limit);

        // Apply sort order
        $orderDir = ('oldest' === $order) ? 'ASC' : 'DESC';
        $qb->orderBy('dfi.id', $orderDir);

        // Apply WHERE conditions using indexed columns and JSON_EXTRACT
        foreach ($where as $i => $condition) {
            if (!isset($condition['field'], $condition['op'], $condition['value'])) {
                continue;
            }

            $field = $condition['field'];
            $op = $condition['op'];
            $value = $condition['value'];
            $paramName = 'w' . $i;

            // Use indexed columns when available (name → indexed_name, numeric fields → indexed_numeric)
            if ('name' === $field) {
                $columnExpr = 'dfi.indexed_name';
            } else {
                // Fall back to JSON_EXTRACT for arbitrary fields
                $columnExpr = sprintf("JSON_UNQUOTE(JSON_EXTRACT(dfi.item_data, '$.%s'))", $this->sanitizeJsonPath($field));
            }

            $sqlOp = match ($op) {
                'eq'   => '=',
                'neq'  => '!=',
                'gt'   => '>',
                'gte'  => '>=',
                'lt'   => '<',
                'lte'  => '<=',
                'like' => 'LIKE',
                default => '=',
            };

            if ('like' === $op) {
                $qb->andWhere(sprintf('%s %s :%s', $columnExpr, $sqlOp, $paramName))
                    ->setParameter($paramName, '%' . $value . '%');
            } else {
                $qb->andWhere(sprintf('%s %s :%s', $columnExpr, $sqlOp, $paramName))
                    ->setParameter($paramName, $value);
            }
        }

        $rows = $qb->executeQuery()->fetchAllAssociative();

        $items = [];
        foreach ($rows as $row) {
            $decoded = json_decode($row['item_data'], true);
            if (is_array($decoded)) {
                $items[] = $decoded;
            }
        }

        return $items;
    }

    /**
     * Count normalized items for a specific feed.
     *
     * @param int $feedId The parent feed ID.
     *
     * @return int Number of stored items.
     */
    public function countItemsForFeed(int $feedId): int
    {
        $conn = $this->getEntityManager()->getConnection();

        return (int) $conn->executeQuery(
            'SELECT COUNT(*) FROM ' . DataFeedItem::TABLE_NAME . ' WHERE feed_id = ?',
            [$feedId]
        )->fetchOne();
    }

    /**
     * Delete all normalized items for a feed (used before re-populating on refresh).
     *
     * @param int $feedId The parent feed ID.
     *
     * @return int Number of deleted rows.
     */
    public function deleteItemsForFeed(int $feedId): int
    {
        $conn = $this->getEntityManager()->getConnection();

        return (int) $conn->executeStatement(
            'DELETE FROM ' . DataFeedItem::TABLE_NAME . ' WHERE feed_id = ?',
            [$feedId]
        );
    }

    /**
     * Bulk insert normalized items for a feed.
     *
     * @param int   $feedId The parent feed ID.
     * @param array<int, array<string, mixed>> $items  The item data arrays to store.
     *
     * @return int Number of inserted rows.
     */
    public function insertItems(int $feedId, array $items): int
    {
        $conn = $this->getEntityManager()->getConnection();
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $inserted = 0;

        foreach ($items as $item) {
            $indexedName = null;
            $indexedNumeric = null;

            // Extract indexed fields: use 'name' or first string field for indexed_name
            if (isset($item['name']) && is_string($item['name'])) {
                $indexedName = mb_substr($item['name'], 0, 255);
            }

            // Extract first numeric field for indexed_numeric
            foreach ($item as $val) {
                if (is_numeric($val) && !is_string($val)) {
                    $indexedNumeric = (float) $val;
                    break;
                }
            }

            // Also check for 'price', 'amount', 'value' as numeric index
            foreach (['price', 'amount', 'value', 'total', 'cost'] as $numField) {
                if (isset($item[$numField]) && is_numeric($item[$numField])) {
                    $indexedNumeric = (float) $item[$numField];
                    break;
                }
            }

            $conn->insert(DataFeedItem::TABLE_NAME, [
                'feed_id'         => $feedId,
                'item_data'       => json_encode($item),
                'indexed_name'    => $indexedName,
                'indexed_numeric' => $indexedNumeric,
                'date_added'      => $now,
            ]);

            ++$inserted;
        }

        return $inserted;
    }

    /**
     * Find all published feeds, ordered by name.
     *
     * @return DataFeed[]
     */
    public function findAllPublished(): array
    {
        $qb = $this->createQueryBuilder('df');
        $qb->where('df.isPublished = :published')
            ->setParameter('published', true)
            ->orderBy('df.name', 'ASC');

        return $qb->getQuery()->getResult();
    }

    /**
     * Get paginated feed data for the admin list table.
     *
     * @param \MauticPlugin\CustomObjectsBundle\DTO\TableConfig $tableConfig Pagination/sort config.
     *
     * @return DataFeed[]
     */
    public function getTableData(\MauticPlugin\CustomObjectsBundle\DTO\TableConfig $tableConfig): array
    {
        $qb = $this->createListQueryBuilder($tableConfig);

        return $qb->getQuery()->getResult();
    }

    /**
     * Get total feed count for pagination.
     *
     * @param \MauticPlugin\CustomObjectsBundle\DTO\TableConfig $tableConfig Pagination/sort config.
     *
     * @return int Total matching feeds.
     */
    public function getCount(\MauticPlugin\CustomObjectsBundle\DTO\TableConfig $tableConfig): int
    {
        $qb = $this->createListQueryBuilder($tableConfig);
        $qb->select($qb->expr()->countDistinct(DataFeed::TABLE_ALIAS));
        $qb->setMaxResults(1);
        $qb->setFirstResult(0);
        $qb->resetDQLPart('orderBy');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Create the base query builder for the admin list, with search and pagination.
     */
    private function createListQueryBuilder(\MauticPlugin\CustomObjectsBundle\DTO\TableConfig $tableConfig): \Doctrine\ORM\QueryBuilder
    {
        $qb = $this->createQueryBuilder(DataFeed::TABLE_ALIAS);
        $tableConfig->configureOrmQueryBuilder($qb);

        $search = $tableConfig->getParameter('search');
        if ($search) {
            $qb->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->like(DataFeed::TABLE_ALIAS . '.name', ':search'),
                    $qb->expr()->like(DataFeed::TABLE_ALIAS . '.alias', ':search')
                )
            );
            $qb->setParameter('search', '%' . $search . '%');
        }

        return $qb;
    }

    /**
     * Check if the normalized items table exists.
     *
     * @return bool True if the table is available.
     */
    public function hasItemsTable(): bool
    {
        try {
            $conn = $this->getEntityManager()->getConnection();
            $conn->executeQuery('SELECT 1 FROM ' . DataFeedItem::TABLE_NAME . ' LIMIT 1');

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Sanitize a field name for use in JSON_EXTRACT path.
     * Only allows alphanumeric characters and underscores.
     *
     * @param string $field The field name to sanitize.
     *
     * @return string Safe field name for JSON path.
     */
    private function sanitizeJsonPath(string $field): string
    {
        return preg_replace('/[^a-zA-Z0-9_]/', '', $field);
    }
}
