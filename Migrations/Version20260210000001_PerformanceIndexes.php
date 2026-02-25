<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

/**
 * Session 38 Performance Optimization — Database Indexes.
 *
 * Adds performance indexes for frequently queried columns:
 * - custom_item.custom_object_id (for filtering by object)
 * - custom_item.date_added (for sorting by date)
 * - custom_item.date_modified (for sorting by modified date)
 * - media_file_metadata.mime_type (for filtering by type)
 *
 * Target: <100ms query times for 1000+ items.
 */
class Version20260210000001_PerformanceIndexes extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        $prefix = $this->tablePrefix;

        // Check if custom_item table exists
        if (!$schema->hasTable($prefix.'custom_item')) {
            return false;
        }

        $table = $schema->getTable($prefix.'custom_item');

        // Check if indexes already exist (by column, not by name)
        $indexes = $table->getIndexes();
        $hasObjectIdIndex = false;
        $hasDateAddedIndex = false;
        $hasDateModifiedIndex = false;

        foreach ($indexes as $index) {
            $columns = $index->getColumns();
            if (in_array('custom_object_id', $columns, true)) {
                $hasObjectIdIndex = true;
            }
            if (in_array('date_added', $columns, true)) {
                $hasDateAddedIndex = true;
            }
            if (in_array('date_modified', $columns, true)) {
                $hasDateModifiedIndex = true;
            }
        }

        // Apply migration if any index is missing
        return !$hasObjectIdIndex || !$hasDateAddedIndex || !$hasDateModifiedIndex;
    }

    protected function up(): void
    {
        $prefix = $this->tablePrefix;
        $conn = $this->entityManager->getConnection();

        // Check table existence via raw query (safer than Schema check in up())
        $tableExists = $conn->executeQuery(
            "SHOW TABLES LIKE '{$prefix}custom_item'"
        )->rowCount() > 0;

        if (!$tableExists) {
            return;
        }

        // Add indexes if they don't exist (use IF NOT EXISTS or check first)
        // Note: MySQL CREATE INDEX IF NOT EXISTS requires MySQL 5.7.4+
        // For compatibility, check first then add

        $existingIndexes = $conn->executeQuery(
            "SHOW INDEX FROM {$prefix}custom_item"
        )->fetchAllAssociative();

        $indexColumns = [];
        foreach ($existingIndexes as $row) {
            $indexColumns[$row['Column_name']] = true;
        }

        // Add custom_object_id index
        if (!isset($indexColumns['custom_object_id'])) {
            $this->addSql("CREATE INDEX IDX_custom_item_object_id ON {$prefix}custom_item (custom_object_id)");
        }

        // Add date_added index
        if (!isset($indexColumns['date_added'])) {
            $this->addSql("CREATE INDEX IDX_custom_item_date_added ON {$prefix}custom_item (date_added)");
        }

        // Add date_modified index
        if (!isset($indexColumns['date_modified'])) {
            $this->addSql("CREATE INDEX IDX_custom_item_date_modified ON {$prefix}custom_item (date_modified)");
        }

        // Add mime_type index for media_file_metadata if table exists
        $mediaTableExists = $conn->executeQuery(
            "SHOW TABLES LIKE '{$prefix}media_file_metadata'"
        )->rowCount() > 0;

        if ($mediaTableExists) {
            $mediaIndexes = $conn->executeQuery(
                "SHOW INDEX FROM {$prefix}media_file_metadata"
            )->fetchAllAssociative();

            $mediaIndexColumns = [];
            foreach ($mediaIndexes as $row) {
                $mediaIndexColumns[$row['Column_name']] = true;
            }

            if (!isset($mediaIndexColumns['mime_type'])) {
                $this->addSql("CREATE INDEX IDX_media_mime_type ON {$prefix}media_file_metadata (mime_type)");
            }
        }
    }
}
