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
 * Clean orphan records before adding foreign key constraints.
 *
 * This command MUST be run before the FK migration (Version_0_0_28).
 */
#[AsCommand(
    name: 'mautic:custom-objects:clean-orphans',
    description: 'Clean orphan records before adding foreign keys',
)]
class CleanOrphanRecordsCommand extends Command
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
            ->setDescription('Clean orphan records before adding foreign keys')
            ->setHelp('This command must be run BEFORE the FK migration to prevent constraint violations')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be deleted without actually deleting');
    }
    
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = $input->getOption('dry-run');
        
        $io->title('Custom Objects Orphan Record Cleanup');
        
        if ($dryRun) {
            $io->warning('DRY RUN MODE - No records will be deleted');
        } else {
            $io->caution('This will DELETE orphan records. Make sure you have a database backup!');
            if (!$io->confirm('Continue with cleanup?', false)) {
                $io->info('Cleanup cancelled');
                return Command::SUCCESS;
            }
        }
        
        $totalCleaned = 0;
        
        // 1. Clean orphan custom_item_xref_contact with deleted contacts
        $totalCleaned += $this->cleanOrphanContactXrefs($io, $dryRun);
        
        // 2. Clean orphan custom_item_xref_contact with deleted items
        $totalCleaned += $this->cleanOrphanItemXrefs($io, $dryRun);
        
        // 3. Clean orphan custom_field_value_* with deleted fields
        $totalCleaned += $this->cleanOrphanFieldValues($io, $dryRun);
        
        // 4. Clean orphan custom_field_value_* with deleted items
        $totalCleaned += $this->cleanOrphanValueItems($io, $dryRun);
        
        // 5. Clean orphan custom_item_xref_custom_item
        $totalCleaned += $this->cleanOrphanItemToItemXrefs($io, $dryRun);
        
        if ($totalCleaned > 0) {
            if ($dryRun) {
                $io->warning(sprintf('Would clean %d total orphan records', $totalCleaned));
            } else {
                $io->success(sprintf('Cleaned %d total orphan records', $totalCleaned));
                $io->info('You can now safely run the FK migration');
            }
        } else {
            $io->success('No orphan records found - database is clean!');
        }
        
        return Command::SUCCESS;
    }
    
    private function cleanOrphanContactXrefs(SymfonyStyle $io, bool $dryRun): int
    {
        $prefix = MAUTIC_TABLE_PREFIX;
        
        $io->section('Checking custom_item_xref_contact → contacts');
        
        $count = (int) $this->connection->fetchOne("
            SELECT COUNT(*) FROM {$prefix}custom_item_xref_contact cxc
            LEFT JOIN {$prefix}leads l ON cxc.contact_id = l.id
            WHERE l.id IS NULL
        ");
        
        if ($count > 0) {
            $io->warning(sprintf('Found %d xrefs with deleted contacts', $count));
            
            if (!$dryRun) {
                $deleted = $this->connection->executeStatement("
                    DELETE cxc FROM {$prefix}custom_item_xref_contact cxc
                    LEFT JOIN {$prefix}leads l ON cxc.contact_id = l.id
                    WHERE l.id IS NULL
                ");
                $io->text(sprintf('[OK] Cleaned %d orphan contact xrefs', $deleted));
            }
        } else {
            $io->text('[OK] No orphan contact xrefs found');
        }
        
        return $count;
    }
    
    private function cleanOrphanItemXrefs(SymfonyStyle $io, bool $dryRun): int
    {
        $prefix = MAUTIC_TABLE_PREFIX;
        
        $io->section('Checking custom_item_xref_contact → items');
        
        $count = (int) $this->connection->fetchOne("
            SELECT COUNT(*) FROM {$prefix}custom_item_xref_contact cxc
            LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id = ci.id
            WHERE ci.id IS NULL
        ");
        
        if ($count > 0) {
            $io->warning(sprintf('Found %d xrefs with deleted items', $count));
            
            if (!$dryRun) {
                $deleted = $this->connection->executeStatement("
                    DELETE cxc FROM {$prefix}custom_item_xref_contact cxc
                    LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id = ci.id
                    WHERE ci.id IS NULL
                ");
                $io->text(sprintf('[OK] Cleaned %d orphan item xrefs', $deleted));
            }
        } else {
            $io->text('[OK] No orphan item xrefs found');
        }
        
        return $count;
    }
    
    private function cleanOrphanFieldValues(SymfonyStyle $io, bool $dryRun): int
    {
        $prefix = MAUTIC_TABLE_PREFIX;
        $valueTypes = ['datetime', 'date', 'int', 'text', 'option'];
        
        $io->section('Checking custom_field_value_* → custom_field');
        
        $totalCount = 0;
        
        foreach ($valueTypes as $type) {
            $count = (int) $this->connection->fetchOne("
                SELECT COUNT(*) FROM {$prefix}custom_field_value_{$type} cfv
                LEFT JOIN {$prefix}custom_field cf ON cfv.custom_field_id = cf.id
                WHERE cf.id IS NULL
            ");
            
            if ($count > 0) {
                $io->warning(sprintf('Found %d orphan %s values with deleted fields', $count, $type));
                
                if (!$dryRun) {
                    $deleted = $this->connection->executeStatement("
                        DELETE cfv FROM {$prefix}custom_field_value_{$type} cfv
                        LEFT JOIN {$prefix}custom_field cf ON cfv.custom_field_id = cf.id
                        WHERE cf.id IS NULL
                    ");
                    $io->text(sprintf('[OK] Cleaned %d orphan %s field values', $deleted, $type));
                }
                
                $totalCount += $count;
            }
        }
        
        if ($totalCount === 0) {
            $io->text('[OK] No orphan field values found');
        }
        
        return $totalCount;
    }
    
    private function cleanOrphanValueItems(SymfonyStyle $io, bool $dryRun): int
    {
        $prefix = MAUTIC_TABLE_PREFIX;
        $valueTypes = ['datetime', 'date', 'int', 'text', 'option'];
        
        $io->section('Checking custom_field_value_* → custom_item');
        
        $totalCount = 0;
        
        foreach ($valueTypes as $type) {
            $count = (int) $this->connection->fetchOne("
                SELECT COUNT(*) FROM {$prefix}custom_field_value_{$type} cfv
                LEFT JOIN {$prefix}custom_item ci ON cfv.custom_item_id = ci.id
                WHERE ci.id IS NULL
            ");
            
            if ($count > 0) {
                $io->warning(sprintf('Found %d orphan %s values with deleted items', $count, $type));
                
                if (!$dryRun) {
                    $deleted = $this->connection->executeStatement("
                        DELETE cfv FROM {$prefix}custom_field_value_{$type} cfv
                        LEFT JOIN {$prefix}custom_item ci ON cfv.custom_item_id = ci.id
                        WHERE ci.id IS NULL
                    ");
                    $io->text(sprintf('[OK] Cleaned %d orphan %s values', $deleted, $type));
                }
                
                $totalCount += $count;
            }
        }
        
        if ($totalCount === 0) {
            $io->text('[OK] No orphan value items found');
        }
        
        return $totalCount;
    }
    
    private function cleanOrphanItemToItemXrefs(SymfonyStyle $io, bool $dryRun): int
    {
        $prefix = MAUTIC_TABLE_PREFIX;
        
        $io->section('Checking custom_item_xref_custom_item');
        
        // Check higher side
        $countHigher = (int) $this->connection->fetchOne("
            SELECT COUNT(*) FROM {$prefix}custom_item_xref_custom_item cxc
            LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id_higher = ci.id
            WHERE ci.id IS NULL
        ");
        
        // Check lower side
        $countLower = (int) $this->connection->fetchOne("
            SELECT COUNT(*) FROM {$prefix}custom_item_xref_custom_item cxc
            LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id_lower = ci.id
            WHERE ci.id IS NULL
        ");
        
        $totalCount = $countHigher + $countLower;
        
        if ($totalCount > 0) {
            $io->warning(sprintf('Found %d orphan item-to-item xrefs', $totalCount));
            
            if (!$dryRun) {
                // Clean higher side
                if ($countHigher > 0) {
                    $this->connection->executeStatement("
                        DELETE cxc FROM {$prefix}custom_item_xref_custom_item cxc
                        LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id_higher = ci.id
                        WHERE ci.id IS NULL
                    ");
                }
                
                // Clean lower side
                if ($countLower > 0) {
                    $this->connection->executeStatement("
                        DELETE cxc FROM {$prefix}custom_item_xref_custom_item cxc
                        LEFT JOIN {$prefix}custom_item ci ON cxc.custom_item_id_lower = ci.id
                        WHERE ci.id IS NULL
                    ");
                }
                
                $io->text(sprintf('[OK] Cleaned %d orphan item-to-item xrefs', $totalCount));
            }
        } else {
            $io->text('[OK] No orphan item-to-item xrefs found');
        }
        
        return $totalCount;
    }
}
