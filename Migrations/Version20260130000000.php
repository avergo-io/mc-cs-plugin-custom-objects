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

class Version20260130000000 extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        $table = $schema->getTable($this->concatPrefix('custom_item'));

        if (!$table->hasColumn('unique_hash')) {
            return false;
        }

        // Check for any unique index covering unique_hash (name may vary)
        foreach ($table->getIndexes() as $index) {
            if ($index->isUnique() && \in_array('unique_hash', $index->getColumns(), true)) {
                return false;
            }
        }

        return true;
    }

    protected function up(): void
    {
        $prefix = $this->tablePrefix;

        // Remove any existing duplicate unique_hash values (keep oldest)
        $this->addSql("
            DELETE ci1 FROM {$prefix}custom_item ci1
            INNER JOIN {$prefix}custom_item ci2
            WHERE ci1.unique_hash = ci2.unique_hash
            AND ci1.unique_hash IS NOT NULL
            AND ci1.id > ci2.id
        ");

        // Add unique index on unique_hash column
        $this->addSql("
            CREATE UNIQUE INDEX UNIQ_custom_item_unique_hash
            ON {$prefix}custom_item (unique_hash)
        ");
    }
}
