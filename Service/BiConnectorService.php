<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * BI Connector Service for Custom Objects.
 *
 * Provides data export and metrics collection for business intelligence tools:
 * - Prometheus-compatible metrics endpoint (/metrics format)
 * - Scheduled data exports (CSV, JSON) for BI tools
 * - Custom Objects usage analytics
 * - Token rendering performance metrics
 */
class BiConnectorService
{
    private Connection $connection;
    private LoggerInterface $logger;

    public function __construct(Connection $connection, LoggerInterface $logger)
    {
        $this->connection = $connection;
        $this->logger = $logger;
    }

    /**
     * Generate Prometheus-compatible metrics output.
     *
     * @return string Prometheus text exposition format
     */
    public function getPrometheusMetrics(): string
    {
        $lines = [];
        $lines[] = '# HELP custom_objects_total Total number of custom objects';
        $lines[] = '# TYPE custom_objects_total gauge';

        try {
            $objectCount = (int) $this->connection->executeQuery('SELECT COUNT(*) FROM custom_object')->fetchOne();
            $lines[] = "custom_objects_total {$objectCount}";

            $lines[] = '# HELP custom_objects_published Published custom objects';
            $lines[] = '# TYPE custom_objects_published gauge';
            $publishedCount = (int) $this->connection->executeQuery(
                'SELECT COUNT(*) FROM custom_object WHERE is_published = 1'
            )->fetchOne();
            $lines[] = "custom_objects_published {$publishedCount}";

            $lines[] = '# HELP custom_items_total Total custom items';
            $lines[] = '# TYPE custom_items_total gauge';
            $itemCount = (int) $this->connection->executeQuery('SELECT COUNT(*) FROM custom_item')->fetchOne();
            $lines[] = "custom_items_total {$itemCount}";

            $lines[] = '# HELP custom_items_published Published custom items';
            $lines[] = '# TYPE custom_items_published gauge';
            $publishedItems = (int) $this->connection->executeQuery(
                'SELECT COUNT(*) FROM custom_item WHERE is_published = 1'
            )->fetchOne();
            $lines[] = "custom_items_published {$publishedItems}";

            $lines[] = '# HELP custom_item_contact_links Total contact-to-item links';
            $lines[] = '# TYPE custom_item_contact_links gauge';
            $linkCount = (int) $this->connection->executeQuery(
                'SELECT COUNT(*) FROM custom_item_xref_contact'
            )->fetchOne();
            $lines[] = "custom_item_contact_links {$linkCount}";

            $lines[] = '# HELP custom_fields_total Total custom fields';
            $lines[] = '# TYPE custom_fields_total gauge';
            $fieldCount = (int) $this->connection->executeQuery('SELECT COUNT(*) FROM custom_field')->fetchOne();
            $lines[] = "custom_fields_total {$fieldCount}";

            // Per-object metrics
            $lines[] = '# HELP custom_items_per_object Items per custom object';
            $lines[] = '# TYPE custom_items_per_object gauge';
            $perObject = $this->connection->executeQuery(
                'SELECT co.alias, COUNT(ci.id) as cnt
                 FROM custom_object co
                 LEFT JOIN custom_item ci ON ci.custom_object_id = co.id
                 GROUP BY co.id, co.alias'
            )->fetchAllAssociative();

            foreach ($perObject as $row) {
                $alias = preg_replace('/[^a-zA-Z0-9_]/', '_', $row['alias']);
                $lines[] = "custom_items_per_object{object=\"{$alias}\"} {$row['cnt']}";
            }

            // Data feed metrics
            try {
                $lines[] = '# HELP custom_data_feeds_total Total data feeds';
                $lines[] = '# TYPE custom_data_feeds_total gauge';
                $feedCount = (int) $this->connection->executeQuery('SELECT COUNT(*) FROM custom_data_feed')->fetchOne();
                $lines[] = "custom_data_feeds_total {$feedCount}";

                $lines[] = '# HELP custom_data_feeds_stale Stale data feeds (past refresh interval)';
                $lines[] = '# TYPE custom_data_feeds_stale gauge';
                $staleFeedCount = (int) $this->connection->executeQuery(
                    'SELECT COUNT(*) FROM custom_data_feed
                     WHERE is_published = 1
                       AND (last_fetched IS NULL OR DATE_ADD(last_fetched, INTERVAL refresh_interval SECOND) < NOW())'
                )->fetchOne();
                $lines[] = "custom_data_feeds_stale {$staleFeedCount}";
            } catch (\Throwable $e) {
                // data_feed table may not exist
            }
        } catch (\Throwable $e) {
            $this->logger->error('[BI] Metrics generation failed: {error}', ['error' => $e->getMessage()]);
            $lines[] = '# ERROR: Failed to collect metrics';
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Export Custom Object data in a format suitable for BI tools.
     *
     * @param string $format   Export format: 'csv' or 'json'
     * @param string|null $objectAlias  Object alias to export, or null for all
     * @param int    $limit    Max records
     *
     * @return array{format: string, data: string, record_count: int, exported_at: string}
     */
    public function exportData(string $format = 'json', ?string $objectAlias = null, int $limit = 10000): array
    {
        try {
            $query = 'SELECT co.alias as object_alias, co.name_singular as object_name,
                             ci.id as item_id, ci.name as item_name,
                             ci.date_added, ci.date_modified, ci.is_published
                      FROM custom_item ci
                      INNER JOIN custom_object co ON co.id = ci.custom_object_id';

            $params = [];
            if (null !== $objectAlias) {
                $query .= ' WHERE co.alias = :alias';
                $params['alias'] = $objectAlias;
            }

            $query .= ' ORDER BY co.alias, ci.date_added DESC LIMIT ' . min($limit, 50000);

            $rows = $this->connection->executeQuery($query, $params)->fetchAllAssociative();

            if ('csv' === $format) {
                $data = $this->toCsv($rows);
            } else {
                $data = json_encode($rows, JSON_PRETTY_PRINT);
            }

            return [
                'format' => $format,
                'data' => $data,
                'record_count' => count($rows),
                'exported_at' => (new \DateTimeImmutable())->format('c'),
            ];
        } catch (\Throwable $e) {
            $this->logger->error('[BI] Export failed: {error}', ['error' => $e->getMessage()]);
            return [
                'format' => $format,
                'data' => '',
                'record_count' => 0,
                'exported_at' => (new \DateTimeImmutable())->format('c'),
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Get usage analytics for Custom Objects over a time period.
     *
     * @return array{objects: array, items_created: array, links_created: array}
     */
    public function getUsageAnalytics(int $days = 30): array
    {
        $since = (new \DateTimeImmutable())->modify("-{$days} days")->format('Y-m-d');
        $analytics = ['period_days' => $days, 'since' => $since];

        try {
            // Items created over period, grouped by day
            $analytics['items_created_by_day'] = $this->connection->executeQuery(
                "SELECT DATE(date_added) as day, COUNT(*) as cnt
                 FROM custom_item
                 WHERE date_added >= :since
                 GROUP BY DATE(date_added)
                 ORDER BY day",
                ['since' => $since]
            )->fetchAllAssociative();

            // Items per object
            $analytics['items_by_object'] = $this->connection->executeQuery(
                'SELECT co.alias, co.name_singular, COUNT(ci.id) as total_items,
                        SUM(CASE WHEN ci.date_added >= :since THEN 1 ELSE 0 END) as new_items
                 FROM custom_object co
                 LEFT JOIN custom_item ci ON ci.custom_object_id = co.id
                 GROUP BY co.id, co.alias, co.name_singular',
                ['since' => $since]
            )->fetchAllAssociative();

            // Contact links created
            $analytics['contact_links_by_day'] = $this->connection->executeQuery(
                "SELECT DATE(date_added) as day, COUNT(*) as cnt
                 FROM custom_item_xref_contact
                 WHERE date_added >= :since
                 GROUP BY DATE(date_added)
                 ORDER BY day",
                ['since' => $since]
            )->fetchAllAssociative();

            // Top objects by contact engagement
            $analytics['top_objects_by_engagement'] = $this->connection->executeQuery(
                'SELECT co.alias, co.name_singular, COUNT(DISTINCT xref.contact_id) as unique_contacts
                 FROM custom_object co
                 INNER JOIN custom_item ci ON ci.custom_object_id = co.id
                 INNER JOIN custom_item_xref_contact xref ON xref.custom_item_id = ci.id
                 GROUP BY co.id, co.alias, co.name_singular
                 ORDER BY unique_contacts DESC
                 LIMIT 10'
            )->fetchAllAssociative();
        } catch (\Throwable $e) {
            $this->logger->error('[BI] Analytics query failed: {error}', ['error' => $e->getMessage()]);
            $analytics['error'] = $e->getMessage();
        }

        return $analytics;
    }

    /**
     * Convert array of rows to CSV string.
     */
    private function toCsv(array $rows): string
    {
        if (empty($rows)) {
            return '';
        }

        $output = fopen('php://temp', 'r+');
        // Header
        fputcsv($output, array_keys($rows[0]));
        // Rows
        foreach ($rows as $row) {
            fputcsv($output, $row);
        }
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return $csv;
    }
}
