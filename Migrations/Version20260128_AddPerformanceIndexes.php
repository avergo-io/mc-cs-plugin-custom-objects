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

class Version20260128_AddPerformanceIndexes extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        $table = $schema->getTable($this->concatPrefix('custom_item'));

        return !$table->hasIndex($this->concatPrefix('idx_custom_item_object_modified'));
    }

    protected function up(): void
    {
        $prefix = $this->tablePrefix;

        $this->addSql("CREATE INDEX {$prefix}idx_custom_item_object_modified
            ON {$prefix}custom_item(custom_object_id, date_modified DESC)");

        $this->addSql("CREATE INDEX {$prefix}idx_custom_item_object_name
            ON {$prefix}custom_item(custom_object_id, name)");

        $this->addSql("CREATE INDEX {$prefix}idx_cfv_text_item_field
            ON {$prefix}custom_field_value_text(custom_item_id, custom_field_id)");

        $this->addSql("CREATE INDEX {$prefix}idx_cfv_int_item_field
            ON {$prefix}custom_field_value_int(custom_item_id, custom_field_id)");

        $this->addSql("CREATE INDEX {$prefix}idx_cfv_date_item_field
            ON {$prefix}custom_field_value_date(custom_item_id, custom_field_id)");

        $this->addSql("CREATE INDEX {$prefix}idx_cfv_datetime_item_field
            ON {$prefix}custom_field_value_datetime(custom_item_id, custom_field_id)");

        $this->addSql("CREATE INDEX {$prefix}idx_xref_contact_item
            ON {$prefix}custom_item_xref_contact(contact_id, custom_item_id)");

        $this->addSql("CREATE INDEX {$prefix}idx_xref_contact_date
            ON {$prefix}custom_item_xref_contact(contact_id, date_added DESC)");

        $this->addSql("CREATE INDEX {$prefix}idx_xref_item_higher_lower
            ON {$prefix}custom_item_xref_custom_item(custom_item_id_higher, custom_item_id_lower)");

        $this->addSql("CREATE INDEX {$prefix}idx_custom_item_segment
            ON {$prefix}custom_item(custom_object_id, is_published, date_modified)");
    }
}
