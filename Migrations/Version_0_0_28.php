<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\SchemaException;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;

/**
 * Add foreign key constraints to prevent orphan records.
 * 
 * IMPORTANT: Run 'mautic:custom-objects:clean-orphans' command BEFORE running this migration.
 */
class Version_0_0_28 extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        try {
            $xrefTable = $schema->getTable($this->concatPrefix('custom_item_xref_contact'));
            
            // Check if FK already exists
            foreach ($xrefTable->getForeignKeys() as $fk) {
                if (in_array('contact_id', $fk->getLocalColumns(), true)) {
                    return false; // Already has FK
                }
            }
            
            return true;
        } catch (SchemaException $e) {
            return false;
        }
    }

    public function up(): void
    {
        $prefix = MAUTIC_TABLE_PREFIX;
        
        // 1. custom_item_xref_contact → leads (CASCADE delete)
        $this->addSql("
            ALTER TABLE {$prefix}custom_item_xref_contact
            ADD CONSTRAINT FK_custom_item_xref_contact_lead
            FOREIGN KEY (contact_id)
            REFERENCES {$prefix}leads (id)
            ON DELETE CASCADE
        ");
        
        // 2. custom_item_xref_contact → custom_item (CASCADE delete)
        $this->addSql("
            ALTER TABLE {$prefix}custom_item_xref_contact
            ADD CONSTRAINT FK_custom_item_xref_contact_item
            FOREIGN KEY (custom_item_id)
            REFERENCES {$prefix}custom_item (id)
            ON DELETE CASCADE
        ");
        
        // 3. custom_field_value_* → custom_field (CASCADE delete)
        $valueTypes = ['datetime', 'date', 'int', 'text', 'option'];
        foreach ($valueTypes as $type) {
            $this->addSql("
                ALTER TABLE {$prefix}custom_field_value_{$type}
                ADD CONSTRAINT FK_custom_field_value_{$type}_field
                FOREIGN KEY (custom_field_id)
                REFERENCES {$prefix}custom_field (id)
                ON DELETE CASCADE
            ");
        }
        
        // 4. custom_field_value_* → custom_item (CASCADE delete)
        foreach ($valueTypes as $type) {
            $this->addSql("
                ALTER TABLE {$prefix}custom_field_value_{$type}
                ADD CONSTRAINT FK_custom_field_value_{$type}_item
                FOREIGN KEY (custom_item_id)
                REFERENCES {$prefix}custom_item (id)
                ON DELETE CASCADE
            ");
        }
        
        // 5. custom_item → custom_object (RESTRICT delete)
        $this->addSql("
            ALTER TABLE {$prefix}custom_item
            ADD CONSTRAINT FK_custom_item_object
            FOREIGN KEY (custom_object_id)
            REFERENCES {$prefix}custom_object (id)
            ON DELETE RESTRICT
        ");
        
        // 6. custom_field → custom_object (RESTRICT delete)
        $this->addSql("
            ALTER TABLE {$prefix}custom_field
            ADD CONSTRAINT FK_custom_field_object
            FOREIGN KEY (custom_object_id)
            REFERENCES {$prefix}custom_object (id)
            ON DELETE RESTRICT
        ");
        
        // 7. custom_item_xref_custom_item constraints
        $this->addSql("
            ALTER TABLE {$prefix}custom_item_xref_custom_item
            ADD CONSTRAINT FK_custom_item_xref_custom_item_higher
            FOREIGN KEY (custom_item_id_higher)
            REFERENCES {$prefix}custom_item (id)
            ON DELETE CASCADE
        ");
        
        $this->addSql("
            ALTER TABLE {$prefix}custom_item_xref_custom_item
            ADD CONSTRAINT FK_custom_item_xref_custom_item_lower
            FOREIGN KEY (custom_item_id_lower)
            REFERENCES {$prefix}custom_item (id)
            ON DELETE CASCADE
        ");
    }
}
