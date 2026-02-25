<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Model;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Model\FormModel;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Translation\Translator;
use Mautic\CoreBundle\Twig\Helper\FormatterHelper;
use Mautic\LeadBundle\Entity\Import;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\CustomObjectsBundle\DTO\ImportLogDTO;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Service\CircuitBreaker;
use MauticPlugin\CustomObjectsBundle\Service\MemoryMonitor;
use MauticPlugin\CustomObjectsBundle\Service\QueryPerformanceLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class CustomItemImportModel extends FormModel
{
    private EntityManager $entityManager;
    private CustomItemModel $customItemModel;
    private FormatterHelper $formatterHelper;
    private ?MemoryMonitor $memoryMonitor;
    private ?CircuitBreaker $circuitBreaker;
    private ?QueryPerformanceLogger $queryPerformanceLogger;

    /** @var int Default batch size for chunked processing */
    private int $batchSize = 100;

    /** @var bool Enable adaptive batch sizing based on memory pressure */
    private bool $adaptiveBatchSizing = true;

    public function __construct(
        EntityManagerInterface $em,
        CorePermissions $security,
        EventDispatcherInterface $dispatcher,
        UrlGeneratorInterface $router,
        Translator $translator,
        UserHelper $userHelper,
        LoggerInterface $logger,
        CoreParametersHelper $coreParametersHelper,
        CustomItemModel $customItemModel,
        FormatterHelper $formatterHelper,
        ?MemoryMonitor $memoryMonitor = null,
        ?CircuitBreaker $circuitBreaker = null,
        ?QueryPerformanceLogger $queryPerformanceLogger = null,
        int $batchSize = 100
    ) {
        parent::__construct($em, $security, $dispatcher, $router, $translator, $userHelper, $logger, $coreParametersHelper);
        $this->entityManager           = $em;
        $this->customItemModel         = $customItemModel;
        $this->formatterHelper         = $formatterHelper;
        $this->memoryMonitor           = $memoryMonitor;
        $this->circuitBreaker          = $circuitBreaker;
        $this->queryPerformanceLogger  = $queryPerformanceLogger;
        $this->batchSize               = max(1, $batchSize);
    }
    
    /**
     * Set batch size for chunked processing.
     */
    public function setBatchSize(int $batchSize): void
    {
        $this->batchSize = max(1, $batchSize);
    }
    
    /**
     * Enable or disable adaptive batch sizing.
     */
    public function setAdaptiveBatchSizing(bool $enabled): void
    {
        $this->adaptiveBatchSizing = $enabled;
    }

    /**
     * @param mixed[] $rowData
     *
     * @return bool updated = true, inserted = false
     */
    public function import(Import $import, array $rowData, CustomObject $customObject, ImportLogDTO $importLogDto = null): bool
    {
        // Check circuit breaker availability
        if ($this->circuitBreaker && !$this->circuitBreaker->isAvailable('custom_item_import')) {
            if ($this->logger) {
                $this->logger->warning('Import operation blocked by circuit breaker');
            }
            throw new \RuntimeException('Import service temporarily unavailable due to repeated failures');
        }
        
        // Wrap import execution in circuit breaker
        if ($this->circuitBreaker) {
            return $this->circuitBreaker->execute(
                fn() => $this->doImport($import, $rowData, $customObject, $importLogDto),
                'custom_item_import'
            );
        }
        
        return $this->doImport($import, $rowData, $customObject, $importLogDto);
    }
    
    /**
     * Internal import logic (extracted for circuit breaker wrapping).
     *
     * @param mixed[] $rowData
     * @return bool
     */
    private function doImport(Import $import, array $rowData, CustomObject $customObject, ?ImportLogDTO $importLogDto): bool
    {
        $matchedFields = $import->getMatchedFields();
        $customItem    = $this->getCustomItem($import, $customObject, $rowData);
        $merged        = (bool) $customItem->getId();
        $contactIds    = [];

        $this->setOwner($import, $customItem);
        foreach ($matchedFields as $csvField => $customFieldId) {
            if (!isset($rowData[$csvField])) {
                continue;
            }

            $csvValue = $rowData[$csvField];

            if (is_string($customFieldId)) {
                if (0 === strcasecmp('linkedContactIds', $customFieldId)) {
                    $contactIds = $this->formatterHelper->simpleCsvToArray($csvValue, 'int');

                    continue;
                }

                if (0 === strcasecmp('customItemName', $customFieldId)) {
                    $customItem->setName($csvValue);

                    continue;
                }

                if (0 === strcasecmp('customItemId', $customFieldId)) {
                    continue;
                }
            }

            try {
                $customFieldValue = $customItem->findCustomFieldValueForFieldId((int) $customFieldId);
            } catch (NotFoundException $e) {
                $customFieldValue = $customItem->createNewCustomFieldValueByFieldId((int) $customFieldId, $csvValue);
            }

            $customFieldValue->setValue($csvValue);
        }

        $customItem->setDefaultValuesForMissingFields();

        $customItem = $this->customItemModel->save($customItem);
        if ($customItem->hasBeenUpdated()) {
            $merged = true;
        }

        $this->linkContacts($customItem, $contactIds, $importLogDto);

        return $merged;
    }
    
    /**
     * Process import rows in batches with memory monitoring.
     *
     * @param Import $import
     * @param array<int, array<string, mixed>> $rows All rows to import
     * @param CustomObject $customObject
     * @param ImportLogDTO|null $importLogDto
     * @return array{inserted: int, updated: int}
     */
    public function processInBatches(Import $import, array $rows, CustomObject $customObject, ?ImportLogDTO $importLogDto = null): array
    {
        $totalRows = count($rows);
        $stats = ['inserted' => 0, 'updated' => 0];
        
        if ($this->memoryMonitor) {
            $this->memoryMonitor->start('custom_item_import');
        }
        
        // Calculate initial batch size (potentially adaptive)
        $currentBatchSize = $this->calculateOptimalBatchSize();
        
        // Process in chunks
        $chunks = array_chunk($rows, $currentBatchSize, true);
        $processedRows = 0;
        
        foreach ($chunks as $chunkIndex => $chunk) {
            $batchId = 'import_batch_' . $chunkIndex;
            
            // Start performance tracking for this batch
            if ($this->queryPerformanceLogger) {
                $this->queryPerformanceLogger->startQuery($batchId, [
                    'batch_index' => $chunkIndex,
                    'batch_size' => count($chunk),
                    'processed_so_far' => $processedRows,
                    'total_rows' => $totalRows,
                ]);
            }
            
            $batchInserts = 0;
            $batchUpdates = 0;
            
            foreach ($chunk as $rowIndex => $rowData) {
                $merged = $this->import($import, $rowData, $customObject, $importLogDto);
                
                if ($merged) {
                    ++$stats['updated'];
                    ++$batchUpdates;
                } else {
                    ++$stats['inserted'];
                    ++$batchInserts;
                }
                
                ++$processedRows;
            }
            
            // Flush and clear EntityManager after each batch
            $this->entityManager->flush();
            $this->entityManager->clear();
            
            // Stop performance tracking
            if ($this->queryPerformanceLogger) {
                $duration = $this->queryPerformanceLogger->stopQuery($batchId, [
                    'rows_processed' => count($chunk),
                    'inserts' => $batchInserts,
                    'updates' => $batchUpdates,
                ]);
                
                // Log slow batches
                if ($duration > 5.0 && $this->logger) {
                    $this->logger->warning('Slow import batch detected', [
                        'batch' => $chunkIndex,
                        'duration_seconds' => $duration,
                        'rows' => count($chunk),
                        'avg_per_row' => $duration / count($chunk),
                    ]);
                }
            }
            
            // Memory monitoring
            if ($this->memoryMonitor) {
                $withinLimits = $this->memoryMonitor->check($processedRows, sprintf(
                    'Processed %d/%d rows (%d chunks)',
                    $processedRows,
                    $totalRows,
                    $chunkIndex + 1
                ));
                
                // Trigger GC if approaching memory limits
                if (!$withinLimits) {
                    $this->memoryMonitor->checkAndCollectGarbage();
                    
                    // Recalculate batch size for next iteration if adaptive sizing enabled
                    if ($this->adaptiveBatchSizing) {
                        $newBatchSize = $this->calculateOptimalBatchSize();
                        if ($newBatchSize !== $currentBatchSize && $this->logger) {
                            $this->logger->info('Adaptive batch sizing adjustment', [
                                'old_size' => $currentBatchSize,
                                'new_size' => $newBatchSize,
                                'memory_usage_percent' => $this->memoryMonitor->getMemoryInfo()['usage_percentage'],
                            ]);
                            $currentBatchSize = $newBatchSize;
                            // Re-chunk remaining rows with new batch size
                            $remainingRows = array_slice($rows, $processedRows, null, true);
                            $chunks = array_chunk($remainingRows, $currentBatchSize, true);
                            array_unshift($chunks, []); // Offset for continuing loop
                        }
                    }
                }
                
                // Stop if memory limit exceeded
                if ($this->memoryMonitor->isMemoryLimitExceeded()) {
                    if ($this->logger) {
                        $this->logger->error('Import stopped: Memory limit exceeded', [
                            'processed_rows' => $processedRows,
                            'total_rows' => $totalRows,
                            'memory_info' => $this->memoryMonitor->getMemoryInfo(),
                        ]);
                    }
                    break;
                }
            }
            
            // Log progress
            if ($this->logger && ($processedRows % 1000 === 0 || $processedRows === $totalRows)) {
                $this->logger->info('Import progress', [
                    'processed' => $processedRows,
                    'total' => $totalRows,
                    'percentage' => round(($processedRows / $totalRows) * 100, 2),
                    'inserted' => $stats['inserted'],
                    'updated' => $stats['updated'],
                ]);
            }
        }
        
        if ($this->memoryMonitor) {
            $this->memoryMonitor->end('custom_item_import');
        }
        
        return $stats;
    }
    
    /**
     * Calculate optimal batch size based on current memory usage.
     *
     * @return int
     */
    private function calculateOptimalBatchSize(): int
    {
        if (!$this->memoryMonitor || !$this->adaptiveBatchSizing) {
            return $this->batchSize;
        }
        
        $memoryInfo = $this->memoryMonitor->getMemoryInfo();
        $usagePercent = $memoryInfo['usage_percentage'] / 100;
        $availablePercent = 1.0 - $usagePercent;
        
        // Scale batch size with available memory
        if ($availablePercent < 0.2) {
            // Critical: reduce to 10% of normal batch size
            return max(10, (int)($this->batchSize * 0.1));
        } elseif ($availablePercent < 0.3) {
            // High pressure: reduce to 25%
            return max(25, (int)($this->batchSize * 0.25));
        } elseif ($availablePercent < 0.5) {
            // Moderate pressure: reduce to 50%
            return max(50, (int)($this->batchSize * 0.5));
        }
        
        // Normal operation: use default batch size
        return $this->batchSize;
    }

    /**
     * @param int[] $contactIds
     */
    private function linkContacts(CustomItem $customItem, array $contactIds, ?ImportLogDTO $importLogDto): void
    {
        foreach ($contactIds as $contactId) {
            $leadRepository = $this->entityManager->getRepository(Lead::class);
            if (method_exists($leadRepository, 'exists') && !$leadRepository->exists((string) $contactId)) {
                if ($importLogDto) {
                    $importLogDto->addWarning(
                        $this->translator->trans('custom.item.import.invalid.contactid.for.link', [
                            '%contactId%'    => $contactId,
                            '%customItemId%' => $customItem->getId(),
                        ])
                    );
                }
                continue;
            }

            $xref = $this->customItemModel->linkEntity($customItem, 'contact', $contactId);
            $customItem->addContactReference($xref);
        }
    }

    private function setOwner(Import $import, CustomItem $customItem): CustomItem
    {
        $owner = $import->getDefault('owner');

        if ($owner) {
            /** @var User $user */
            $user = $this->entityManager->find(User::class, $owner);

            $customItem->setCreatedBy($user);
        }

        return $customItem;
    }

    /**
     * @param mixed[] $rowData
     */
    private function getCustomItem(Import $import, CustomObject $customObject, array $rowData): CustomItem
    {
        $matchedFields = $import->getMatchedFields();
        $customItem    = new CustomItem($customObject);
        $idKey         = array_search(
            strtolower('customItemId'),
            array_map('strtolower', $matchedFields),
            true
        );

        if (false !== $idKey) {
            try {
                $customItem = $this->customItemModel->fetchEntity((int) $rowData[$idKey]);
                $customItem = $this->customItemModel->populateCustomFields($customItem);
            } catch (NotFoundException $e) {
            }
        }

        return $customItem;
    }
    
    /**
     * Process import from file stream instead of full array in memory.
     * This enables processing of unlimited file sizes with constant memory usage.
     *
     * @param Import $import
     * @param string $filePath Path to CSV file
     * @param CustomObject $customObject
     * @param ImportLogDTO|null $importLogDto
     * @return array{inserted: int, updated: int}
     */
    public function processFromStream(Import $import, string $filePath, CustomObject $customObject, ?ImportLogDTO $importLogDto = null): array
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new \InvalidArgumentException("File not found or not readable: {$filePath}");
        }
        
        $stats = ['inserted' => 0, 'updated' => 0];
        
        if ($this->memoryMonitor) {
            $this->memoryMonitor->start('custom_item_import_stream');
        }
        
        $rowIterator = $this->streamCsvRows($filePath);
        $buffer = [];
        $processedRows = 0;
        $chunkIndex = 0;
        
        foreach ($rowIterator as $rowIndex => $row) {
            $buffer[] = $row;
            
            // Process when buffer reaches batch size
            if (count($buffer) >= $this->calculateOptimalBatchSize()) {
                $chunkStats = $this->processBatch($import, $buffer, $customObject, $importLogDto, $chunkIndex, $processedRows);
                $stats['inserted'] += $chunkStats['inserted'];
                $stats['updated'] += $chunkStats['updated'];
                
                $processedRows += count($buffer);
                $buffer = []; // Release memory
                ++$chunkIndex;
                
                // Check memory and circuit breaker health
                if ($this->shouldStopImport($processedRows)) {
                    break;
                }
            }
        }
        
        // Process remaining rows
        if (!empty($buffer)) {
            $chunkStats = $this->processBatch($import, $buffer, $customObject, $importLogDto, $chunkIndex, $processedRows);
            $stats['inserted'] += $chunkStats['inserted'];
            $stats['updated'] += $chunkStats['updated'];
        }
        
        if ($this->memoryMonitor) {
            $this->memoryMonitor->end('custom_item_import_stream');
        }
        
        return $stats;
    }
    
    /**
     * Stream CSV rows as generator for memory-efficient processing.
     *
     * @param string $filePath
     * @return \Generator<int, array<string, mixed>>
     */
    private function streamCsvRows(string $filePath): \Generator
    {
        $handle = fopen($filePath, 'r');
        
        if (false === $handle) {
            throw new \RuntimeException("Failed to open file: {$filePath}");
        }
        
        // Read headers
        $headers = fgetcsv($handle);
        
        if (false === $headers) {
            fclose($handle);
            return;
        }
        
        $rowIndex = 0;
        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) === count($headers)) {
                yield $rowIndex => array_combine($headers, $row);
                ++$rowIndex;
            }
        }
        
        fclose($handle);
    }
    
    /**
     * Process a single batch of rows.
     *
     * @param Import $import
     * @param array<array<string, mixed>> $rows
     * @param CustomObject $customObject
     * @param ImportLogDTO|null $importLogDto
     * @param int $chunkIndex
     * @param int $processedRows
     * @return array{inserted: int, updated: int}
     */
    private function processBatch(Import $import, array $rows, CustomObject $customObject, ?ImportLogDTO $importLogDto, int $chunkIndex, int $processedRows): array
    {
        $stats = ['inserted' => 0, 'updated' => 0];
        $batchId = 'import_batch_' . $chunkIndex;
        
        // Start performance tracking for this batch
        if ($this->queryPerformanceLogger) {
            $this->queryPerformanceLogger->startQuery($batchId, [
                'batch_index' => $chunkIndex,
                'batch_size' => count($rows),
                'processed_so_far' => $processedRows,
            ]);
        }
        
        foreach ($rows as $rowData) {
            $merged = $this->import($import, $rowData, $customObject, $importLogDto);
            
            if ($merged) {
                ++$stats['updated'];
            } else {
                ++$stats['inserted'];
            }
        }
        
        // Flush and clear EntityManager after batch
        $this->entityManager->flush();
        $this->entityManager->clear();
        
        // Stop performance tracking
        if ($this->queryPerformanceLogger) {
            $duration = $this->queryPerformanceLogger->stopQuery($batchId, [
                'rows_processed' => count($rows),
                'inserts' => $stats['inserted'],
                'updates' => $stats['updated'],
            ]);
            
            // Log slow batches
            if ($duration > 5.0 && $this->logger) {
                $this->logger->warning('Slow import batch detected', [
                    'batch' => $chunkIndex,
                    'duration_seconds' => $duration,
                    'rows' => count($rows),
                    'avg_per_row' => $duration / count($rows),
                ]);
            }
        }
        
        // Memory monitoring
        if ($this->memoryMonitor) {
            $this->memoryMonitor->check($processedRows + count($rows));
            
            if (!$this->memoryMonitor->isMemoryLimitExceeded()) {
                $this->memoryMonitor->checkAndCollectGarbage();
            }
        }
        
        return $stats;
    }
    
    /**
     * Check if import should be stopped due to memory or circuit breaker issues.
     *
     * @param int $processedRows
     * @return bool
     */
    private function shouldStopImport(int $processedRows): bool
    {
        // Check memory limit
        if ($this->memoryMonitor && $this->memoryMonitor->isMemoryLimitExceeded()) {
            if ($this->logger) {
                $this->logger->error('Import stopped: Memory limit exceeded', [
                    'processed_rows' => $processedRows,
                    'memory_info' => $this->memoryMonitor->getMemoryInfo(),
                ]);
            }
            return true;
        }
        
        // Check circuit breaker
        if ($this->circuitBreaker && !$this->circuitBreaker->isAvailable('custom_item_import')) {
            if ($this->logger) {
                $this->logger->error('Import stopped: Circuit breaker tripped', [
                    'processed_rows' => $processedRows,
                ]);
            }
            return true;
        }
        
        return false;
    }
}
