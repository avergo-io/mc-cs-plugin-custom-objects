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

class Version20260208000000 extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        return !$schema->hasTable($this->concatPrefix('custom_data_feed_item'));
    }

    protected function up(): void
    {
        $prefix = $this->tablePrefix;

        $this->addSql("
            CREATE TABLE IF NOT EXISTS {$prefix}custom_data_feed_item (
                id INT AUTO_INCREMENT NOT NULL,
                feed_id INT NOT NULL,
                item_data JSON NOT NULL,
                indexed_name VARCHAR(255) DEFAULT NULL,
                indexed_numeric DOUBLE DEFAULT NULL,
                date_added DATETIME DEFAULT NULL,
                INDEX IDX_feed_id (feed_id),
                INDEX IDX_feed_name (feed_id, indexed_name),
                INDEX IDX_feed_numeric (feed_id, indexed_numeric),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
        ");
    }
}
