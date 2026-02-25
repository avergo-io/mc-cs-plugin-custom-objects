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

class Version20260207000000 extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        return !$schema->hasTable($this->concatPrefix('custom_data_feed'));
    }

    protected function up(): void
    {
        $prefix = $this->tablePrefix;

        $this->addSql("
            CREATE TABLE IF NOT EXISTS {$prefix}custom_data_feed (
                id INT AUTO_INCREMENT NOT NULL,
                name VARCHAR(255) NOT NULL,
                alias VARCHAR(255) NOT NULL,
                url TEXT NOT NULL,
                refresh_interval INT DEFAULT 3600 NOT NULL,
                field_mapping JSON NOT NULL,
                cached_data JSON DEFAULT NULL,
                last_fetched DATETIME DEFAULT NULL,
                is_published TINYINT(1) DEFAULT 1 NOT NULL,
                date_added DATETIME DEFAULT NULL,
                date_modified DATETIME DEFAULT NULL,
                created_by INT DEFAULT NULL,
                created_by_user VARCHAR(191) DEFAULT NULL,
                modified_by INT DEFAULT NULL,
                modified_by_user VARCHAR(191) DEFAULT NULL,
                UNIQUE INDEX UNIQ_data_feed_alias (alias),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
        ");
    }
}
