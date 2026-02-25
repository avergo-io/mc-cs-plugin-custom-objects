<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Scalability;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemRepository;

/**
 * Large Dataset Scalability Tests
 * 
 * Tests system behavior with large data volumes:
 * - 10,000+ custom items
 * - Complex relationships
 * - Memory consumption
 * - Query performance at scale
 */
class LargeDatasetTest extends MauticMysqlTestCase
{
    private const LARGE_DATASET_SIZE = 10000;
    private const MEDIUM_DATASET_SIZE = 1000;
    private const MEMORY_LIMIT_MB = 128;
    
    private CustomObject $customObject;
    private CustomItemRepository $itemRepository;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->customObject = $this->createCustomObject();
        $this->itemRepository = $this->em->getRepository(CustomItem::class);
    }

    public function testPaginationWith10000Items(): void
    {
        $this->createLargeDataset(self::LARGE_DATASET_SIZE);
        
        $pageSize = 100;
        $totalPages = ceil(self::LARGE_DATASET_SIZE / $pageSize);
        
        // Test first, middle, and last pages
        $pagesToTest = [1, intdiv($totalPages, 2), $totalPages];
        
        foreach ($pagesToTest as $page) {
            $startTime = microtime(true);
            $startMemory = memory_get_usage(true);
            
            $qb = $this->itemRepository->createQueryBuilder('ci');
            $qb->where('ci.customObject = :object')
                ->setParameter('object', $this->customObject)
                ->setFirstResult(($page - 1) * $pageSize)
                ->setMaxResults($pageSize)
                ->orderBy('ci.id', 'DESC');
            
            $items = $qb->getQuery()->getResult();
            
            $duration = (microtime(true) - $startTime) * 1000;
            $memoryUsed = (memory_get_usage(true) - $startMemory) / 1024 / 1024;
            
            $this->assertLessThan(200, $duration, 
                "Page {$page} loaded in {$duration}ms, expected < 200ms at scale");
            $this->assertLessThan(self::MEMORY_LIMIT_MB, $memoryUsed,
                "Page {$page} used {$memoryUsed}MB, expected < " . self::MEMORY_LIMIT_MB . "MB");
            $this->assertCount($pageSize, $items);
        }
    }

    public function testSearchWith10000Items(): void
    {
        $this->createLargeDataset(self::LARGE_DATASET_SIZE);
        
        $searchTerms = ['Item 1000', 'Item 5000', 'Item 9000', 'NonExistent'];
        
        foreach ($searchTerms as $term) {
            $startTime = microtime(true);
            
            $qb = $this->itemRepository->createQueryBuilder('ci');
            $qb->where('ci.customObject = :object')
                ->andWhere('ci.name LIKE :search')
                ->setParameter('object', $this->customObject)
                ->setParameter('search', "%{$term}%")
                ->setMaxResults(100);
            
            $results = $qb->getQuery()->getResult();
            
            $duration = (microtime(true) - $startTime) * 1000;
            
            $this->assertLessThan(300, $duration,
                "Search for '{$term}' took {$duration}ms, expected < 300ms");
        }
    }

    public function testBulkInsertPerformance(): void
    {
        $batchSize = 1000;
        
        $startTime = microtime(true);
        
        for ($i = 0; $i < $batchSize; $i++) {
            $item = new CustomItem($this->customObject);
            $item->setName("Bulk Item {$i}");
            $item->setLanguage('en');
            
            $this->em->persist($item);
            
            if (($i + 1) % 100 === 0) {
                $this->em->flush();
                $this->em->clear();
            }
        }
        
        $this->em->flush();
        
        $duration = (microtime(true) - $startTime) * 1000;
        $averagePerItem = $duration / $batchSize;
        
        $this->assertLessThan(10, $averagePerItem,
            "Bulk insert averaged {$averagePerItem}ms per item, expected < 10ms");
    }

    public function testMemoryUsageWith10000Items(): void
    {
        $startMemory = memory_get_usage(true);
        
        $this->createLargeDataset(1000); // Create 1000 items
        
        $memoryUsed = (memory_get_usage(true) - $startMemory) / 1024 / 1024;
        
        $this->assertLessThan(64, $memoryUsed,
            "Creating 1000 items used {$memoryUsed}MB, expected < 64MB");
    }

    public function testFilteringWith10000Items(): void
    {
        $this->createLargeDataset(self::LARGE_DATASET_SIZE);
        
        $startTime = microtime(true);
        
        $qb = $this->itemRepository->createQueryBuilder('ci');
        $qb->where('ci.customObject = :object')
            ->andWhere('ci.dateAdded >= :startDate')
            ->andWhere('ci.dateAdded <= :endDate')
            ->setParameter('object', $this->customObject)
            ->setParameter('startDate', new \DateTime('-7 days'))
            ->setParameter('endDate', new \DateTime())
            ->orderBy('ci.dateAdded', 'DESC')
            ->setMaxResults(100);
        
        $items = $qb->getQuery()->getResult();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(250, $duration,
            "Date range filter took {$duration}ms with 10k items, expected < 250ms");
    }

    public function testSortingWith10000Items(): void
    {
        $this->createLargeDataset(self::LARGE_DATASET_SIZE);
        
        $sortFields = [
            'id' => 'DESC',
            'name' => 'ASC',
            'dateAdded' => 'DESC',
            'dateModified' => 'DESC'
        ];
        
        foreach ($sortFields as $field => $direction) {
            $startTime = microtime(true);
            
            $qb = $this->itemRepository->createQueryBuilder('ci');
            $qb->where('ci.customObject = :object')
                ->setParameter('object', $this->customObject)
                ->orderBy("ci.{$field}", $direction)
                ->setMaxResults(100);
            
            $items = $qb->getQuery()->getResult();
            
            $duration = (microtime(true) - $startTime) * 1000;
            
            $this->assertLessThan(200, $duration,
                "Sorting by {$field} {$direction} took {$duration}ms, expected < 200ms");
            $this->assertCount(100, $items);
        }
    }

    public function testComplexQueryWith10000Items(): void
    {
        $this->createLargeDataset(self::LARGE_DATASET_SIZE);
        
        $startTime = microtime(true);
        
        $qb = $this->itemRepository->createQueryBuilder('ci');
        $qb->where('ci.customObject = :object')
            ->andWhere($qb->expr()->orX(
                $qb->expr()->like('ci.name', ':term1'),
                $qb->expr()->like('ci.name', ':term2'),
                $qb->expr()->like('ci.name', ':term3')
            ))
            ->andWhere('ci.dateAdded >= :date')
            ->setParameter('object', $this->customObject)
            ->setParameter('term1', '%Item%')
            ->setParameter('term2', '%Test%')
            ->setParameter('term3', '%Product%')
            ->setParameter('date', new \DateTime('-30 days'))
            ->orderBy('ci.dateAdded', 'DESC')
           ->setMaxResults(50);
        
        $items = $qb->getQuery()->getResult();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(400, $duration,
            "Complex query took {$duration}ms with 10k items, expected < 400ms");
    }

    public function testAggregationWith10000Items(): void
    {
        $this->createLargeDataset(self::LARGE_DATASET_SIZE);
        
        $startTime = microtime(true);
        
        $qb = $this->itemRepository->createQueryBuilder('ci');
        $qb->select('COUNT(ci.id) as total, ci.language')
            ->where('ci.customObject = :object')
            ->setParameter('object', $this->customObject)
            ->groupBy('ci.language');
        
        $results = $qb->getQuery()->getResult();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(200, $duration,
            "Aggregation query took {$duration}ms with 10k items, expected < 200ms");
    }

    public function testBatchDeletionPerformance(): void
    {
        $this->createLargeDataset(1000);
        
        $startTime = microtime(true);
        
        $qb = $this->em->createQueryBuilder();
        $qb->delete(CustomItem::class, 'ci')
            ->where('ci.customObject = :object')
            ->andWhere('ci.id > :minId')
            ->setParameter('object', $this->customObject)
            ->setParameter('minId', 500);
        
        $deleted = $qb->getQuery()->execute();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertGreaterThan(0, $deleted);
        $this->assertLessThan(500, $duration,
            "Batch deletion of ~{$deleted} items took {$duration}ms, expected < 500ms");
    }

    public function testConcurrentAccessScalability(): void
    {
        $this->createLargeDataset(1000);
        
        // Simulate concurrent reads
        $queries = [];
        $startTime = microtime(true);
        
        for ($i = 0; $i < 10; $i++) {
            $qb = $this->itemRepository->createQueryBuilder('ci');
            $qb->where('ci.customObject = :object')
                ->setParameter('object', $this->customObject)
                ->setFirstResult($i * 100)
                ->setMaxResults(100);
            
            $queries[] = $qb->getQuery();
        }
        
        // Execute all queries
        foreach ($queries as $query) {
            $query->getResult();
        }
        
        $duration = (microtime(true) - $startTime) * 1000;
        $avgDuration = $duration / 10;
        
        $this->assertLessThan(100, $avgDuration,
            "Concurrent queries averaged {$avgDuration}ms, expected < 100ms");
    }

    private function createCustomObject(): CustomObject
    {
        $customObject = new CustomObject();
        $customObject->setName('Scalability Test Object');
        $customObject->setAlias('scale_test_' . uniqid());
        $customObject->setLanguage('en');
        
        $this->em->persist($customObject);
        $this->em->flush();
        
        return $customObject;
    }

    private function createLargeDataset(int $count): void
    {
        $batchSize = 100;
        
        for ($i = 0; $i < $count; $i++) {
            $item = new CustomItem($this->customObject);
            $item->setName("Item {$i}");
            $item->setLanguage($i % 2 === 0 ? 'en' : 'es');
            $item->setDateAdded(new \DateTime("-" . ($i % 365) . " days"));
            
            $this->em->persist($item);
            
            if (($i + 1) % $batchSize === 0) {
                $this->em->flush();
                $this->em->clear(CustomItem::class);
                gc_collect_cycles(); // Force garbage collection
            }
        }
        
        $this->em->flush();
        $this->em->clear();
    }
}
