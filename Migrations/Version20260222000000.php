<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

/**
 * Add missing columns to saved_module_templates: source_marketplace_template_id, source_version.
 *
 * These columns exist in the Entity but were omitted from the original CREATE TABLE migration.
 */
class Version20260222000000 extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        $tableName = $this->concatPrefix('custom_object_saved_module_templates');

        // Only applicable if table exists but is missing the new columns
        return $schema->hasTable($tableName)
            && !$schema->getTable($tableName)->hasColumn('source_marketplace_template_id');
    }

    protected function up(): void
    {
        $prefix = $this->tablePrefix;

        $this->addSql("
            ALTER TABLE {$prefix}custom_object_saved_module_templates
                ADD COLUMN source_marketplace_template_id INT DEFAULT NULL,
                ADD COLUMN source_version VARCHAR(20) DEFAULT NULL
        ");

        $this->addSql("
            CREATE INDEX {$prefix}idx_saved_template_marketplace_source
            ON {$prefix}custom_object_saved_module_templates (source_marketplace_template_id)
        ");
    }
}
