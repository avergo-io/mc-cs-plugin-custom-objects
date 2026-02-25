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

class Version20260127000000_AddImportPerformanceIndexes extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        $table = $schema->getTable($this->concatPrefix('custom_item'));

        return !$table->hasIndex($this->concatPrefix('idx_custom_item_object_date'));
    }

    protected function up(): void
    {
        $prefix = $this->tablePrefix;

        $this->addSql("CREATE INDEX {$prefix}idx_custom_item_object_date
            ON {$prefix}custom_item(custom_object_id, date_added DESC)");

        $this->addSql("CREATE INDEX {$prefix}idx_custom_item_created_by
            ON {$prefix}custom_item(created_by)");

        $this->addSql("CREATE INDEX {$prefix}idx_cfv_text_item_field
            ON {$prefix}custom_field_value_text(custom_item_id, custom_field_id)");

        $this->addSql("CREATE INDEX {$prefix}idx_cfv_int_item_field
            ON {$prefix}custom_field_value_int(custom_item_id, custom_field_id)");

        $this->addSql("CREATE INDEX {$prefix}idx_cfv_datetime_item_field
            ON {$prefix}custom_field_value_datetime(custom_item_id, custom_field_id)");

        $this->addSql("CREATE INDEX {$prefix}idx_cfv_option_item_field
            ON {$prefix}custom_field_value_option(custom_item_id, custom_field_id)");

        $this->addSql("CREATE INDEX {$prefix}idx_xref_contact_reverse
            ON {$prefix}custom_item_xref_contact(contact_id, custom_item_id)");
    }
}
