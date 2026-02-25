<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

class Version20260210000000 extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        return !$schema->hasTable($this->concatPrefix('custom_object_saved_module_templates'));
    }

    protected function up(): void
    {
        $prefix = $this->tablePrefix;

        $this->addSql("
            CREATE TABLE IF NOT EXISTS {$prefix}custom_object_saved_module_templates (
                id INT AUTO_INCREMENT NOT NULL,
                name VARCHAR(255) NOT NULL,
                module_type_id VARCHAR(100) NOT NULL,
                trait_values LONGTEXT DEFAULT NULL,
                category VARCHAR(100) DEFAULT NULL,
                thumbnail_html LONGTEXT DEFAULT NULL,
                created_by INT DEFAULT NULL,
                date_added DATETIME DEFAULT NULL,
                is_shared TINYINT(1) NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                INDEX IDX_saved_template_type (module_type_id),
                INDEX IDX_saved_template_category (category),
                INDEX IDX_saved_template_created_by (created_by)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
        ");
    }
}
