<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Detect and optionally fix orphan records in production.
 *
 * This command should be run regularly (e.g., daily via cron) to detect
 * orphan records that may appear if FK constraints are bypassed.
 */
#[AsCommand(
    name: 'mautic:custom-objects:detect-orphans',
    description: 'Detect and optionally fix orphan records',
)]
class DetectOrphanRecordsCommand extends Command
{
    private Connection $connection;
    
    public function __construct(Connection $connection)
    {
        parent::__construct();
        $this->connection = $connection;
    }
    
    protected function configure(): void
    {
        $this
            ->setDescription('Detect and optionally fix orphan records')
            ->addOption('fix', null, InputOption::VALUE_NONE, 'Automatically fix orphan records')
            ->addOption('type', null, InputOption::VALUE_REQUIRED, 'Check specific type: contact_xref, field_value, item_xref, all', 'all');
    }
    
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $fix = $input->getOption('fix');
        $type = $input->getOption('type');
        
        $io->title('Custom Objects Orphan Record Detection');
        
        $orphansFound = 0;
        
        if ($type === 'all' || $type === 'contact_xref') {
            $orphansFound += $this->detectOrphanContactXrefs($io, $fix);
        }
        
        if ($type === 'all' || $type === 'field_value') {
            $orphansFound += $this->detectOrphanFieldValues($io, $fix);
        }
        
        if ($type === 'all' || $type === 'item_xref') {
            $orphansFound += $this->detectOrphanItemXrefs($io, $fix);
        }
        
        if ($orphansFound > 0) {
            $io->warning(sprintf('Found %d orphan records', $orphansFound));
            if (!$fix) {
                $io->note('Run with --fix to automatically clean orphan records');
            }
            return Command::FAILURE;
        } else {
            $io->success('No orphan records found');
            return Command::SUCCESS;
        }
    }
    
    private function detectOrphanContactXrefs(SymfonyStyle $io, bool $fix): int
    {
        $prefix = MAUTIC_TABLE_PREFIX;
        
        $io->section('Checking custom_item_xref_contact');
        
        // Check for deleted contacts
        $orphanContacts = (int) $this->connection->fetchOne("
            SELECT COUNT(*) FROM {$prefix}custom_item_xref_contact cxc
            LEFT JOIN {$prefix}leads l ON cxc.contact_id = l.id
            WHERE l.id IS NULL
        ");
        
        if ($orphanContacts > 0) {
            $io->warning(sprintf('Found %d xrefs with deleted contacts', $orphanContacts));
            
            if ($fix) {
                $deleted = $this->connection->executeStatement("
                    DELETE cxc FROM {$prefix}custom_item_xref_contact cxc
                    LEFT JOIN {$prefix}leads l ON cxc.contact_id = l.id
                    WHERE l.id IS NULL
                ");
                $io->success(sprintf('Cleaned %d orphan contact xrefs', $deleted));
            }
        } else {
            $io->text('[OK] No orphan contact xrefs');
        }
        
        // Check for deleted items
        $orphanItems = (int) $this->connection->fetchOne("
            SELECT COUNT(*) FROM {$prefix}custom_item_xref_contact cxc
            LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id = ci.id
            WHERE ci.id IS NULL
        ");
        
        if ($orphanItems > 0) {
            $io->warning(sprintf('Found %d xrefs with deleted items', $orphanItems));
            
            if ($fix) {
                $deleted = $this->connection->executeStatement("
                    DELETE cxc FROM {$prefix}custom_item_xref_contact cxc
                    LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id = ci.id
                    WHERE ci.id IS NULL
                ");
                $io->success(sprintf('Cleaned %d orphan item xrefs', $deleted));
            }
        } else {
            $io->text('[OK] No orphan item xrefs');
        }
        
        return $orphanContacts + $orphanItems;
    }
    
    private function detectOrphanFieldValues(SymfonyStyle $io, bool $fix): int
    {
        $prefix = MAUTIC_TABLE_PREFIX;
        $valueTypes = ['datetime', 'date', 'int', 'text', 'option'];
        
        $io->section('Checking custom_field_value_*');
        
        $totalOrphans = 0;
        
        foreach ($valueTypes as $type) {
            // Check for deleted fields
            $orphanFields = (int) $this->connection->fetchOne("
                SELECT COUNT(*) FROM {$prefix}custom_field_value_{$type} cfv
                LEFT JOIN {$prefix}custom_field cf ON cfv.custom_field_id = cf.id
                WHERE cf.id IS NULL
            ");
            
            if ($orphanFields > 0) {
                $io->warning(sprintf('Found %d orphan %s values with deleted fields', $orphanFields, $type));
                
                if ($fix) {
                    $deleted = $this->connection->executeStatement("
                        DELETE cfv FROM {$prefix}custom_field_value_{$type} cfv
                        LEFT JOIN {$prefix}custom_field cf ON cfv.custom_field_id = cf.id
                        WHERE cf.id IS NULL
                    ");
                    $io->success(sprintf('Cleaned %d orphan %s field values', $deleted, $type));
                }
                
                $totalOrphans += $orphanFields;
            }
            
            // Check for deleted items
            $orphanItems = (int) $this->connection->fetchOne("
                SELECT COUNT(*) FROM {$prefix}custom_field_value_{$type} cfv
                LEFT JOIN {$prefix}custom_item ci ON cfv.custom_item_id = ci.id
                WHERE ci.id IS NULL
            ");
            
            if ($orphanItems > 0) {
                $io->warning(sprintf('Found %d orphan %s values with deleted items', $orphanItems, $type));
                
                if ($fix) {
                    $deleted = $this->connection->executeStatement("
                        DELETE cfv FROM {$prefix}custom_field_value_{$type} cfv
                        LEFT JOIN {$prefix}custom_item ci ON cfv.custom_item_id = ci.id
                        WHERE ci.id IS NULL
                    ");
                    $io->success(sprintf('Cleaned %d orphan %s item values', $deleted, $type));
                }
                
                $totalOrphans += $orphanItems;
            }
        }
        
        if ($totalOrphans === 0) {
            $io->text('[OK] No orphan field values');
        }
        
        return $totalOrphans;
    }
    
    private function detectOrphanItemXrefs(SymfonyStyle $io, bool $fix): int
    {
        $prefix = MAUTIC_TABLE_PREFIX;
        
        $io->section('Checking custom_item_xref_custom_item');
        
        // Check higher side
        $orphanHigher = (int) $this->connection->fetchOne("
            SELECT COUNT(*) FROM {$prefix}custom_item_xref_custom_item cxc
            LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id_higher = ci.id
            WHERE ci.id IS NULL
        ");
        
        // Check lower side
        $orphanLower = (int) $this->connection->fetchOne("
            SELECT COUNT(*) FROM {$prefix}custom_item_xref_custom_item cxc
            LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id_lower = ci.id
            WHERE ci.id IS NULL
        ");
        
        $totalOrphans = $orphanHigher + $orphanLower;
        
        if ($totalOrphans > 0) {
            $io->warning(sprintf('Found %d orphan item-to-item xrefs', $totalOrphans));
            
            if ($fix) {
                if ($orphanHigher > 0) {
                    $this->connection->executeStatement("
                        DELETE cxc FROM {$prefix}custom_item_xref_custom_item cxc
                        LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id_higher = ci.id
                        WHERE ci.id IS NULL
                    ");
                }
                
                if ($orphanLower > 0) {
                    $this->connection->executeStatement("
                        DELETE cxc FROM {$prefix}custom_item_xref_custom_item cxc
                        LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id_lower = ci.id
                        WHERE ci.id IS NULL
                    ");
                }
                
                $io->success(sprintf('Cleaned %d orphan item-to-item xrefs', $totalOrphans));
            }
        } else {
            $io->text('[OK] No orphan item-to-item xrefs');
        }
        
        return $totalOrphans;
    }
}
