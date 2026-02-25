<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Performance;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemRepository;

/**
 * Query Performance Benchmark Tests
 * 
 * Validates that database queries perform within acceptable thresholds.
 * Benchmarks for pagination, filtering, sorting, and complex queries.
 */
class QueryPerformanceBenchmarkTest extends MauticMysqlTestCase
{
    private const PERFORMANCE_THRESHOLD_MS = 100; // Max 100ms per query
    private const PAGINATION_THRESHOLD_MS = 50;
    private const FILTER_THRESHOLD_MS = 150;
    
    private CustomObject $customObject;
    private CustomItemRepository $itemRepository;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->customObject = $this->createCustomObjectWithFields();
        $this->itemRepository = $this->em->getRepository(CustomItem::class);
    }

    public function testSimpleListQueryPerformance(): void
    {
        // Create test data
        $this->createTestItems(100);
        
        $startTime = microtime(true);
        
        $items = $this->itemRepository->findBy(
            ['customObject' => $this->customObject],
            ['id' => 'DESC'],
            10
        );
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(self::PERFORMANCE_THRESHOLD_MS, $duration, 
            "Simple list query took {$duration}ms, expected < " . self::PERFORMANCE_THRESHOLD_MS . "ms");
        $this->assertCount(10, $items);
    }

    public function testPaginationPerformance(): void
    {
        $this->createTestItems(500);
        
        $pageSize = 20;
        $pages = [1, 10, 25]; // Test first, middle, and last pages
        
        foreach ($pages as $page) {
            $startTime = microtime(true);
            
            $qb = $this->itemRepository->createQueryBuilder('ci');
            $qb->where('ci.customObject = :object')
                ->setParameter('object', $this->customObject)
                ->setFirstResult(($page - 1) * $pageSize)
                ->setMaxResults($pageSize)
                ->orderBy('ci.id', 'DESC');
            
            $items = $qb->getQuery()->getResult();
            
            $duration = (microtime(true) - $startTime) * 1000;
            
            $this->assertLessThan(self::PAGINATION_THRESHOLD_MS, $duration,
                "Pagination query for page {$page} took {$duration}ms, expected < " . self::PAGINATION_THRESHOLD_MS . "ms");
            $this->assertCount($pageSize, $items);
        }
    }

    public function testFilteredQueryPerformance(): void
    {
        $this->createTestItems(200);
        
        $startTime = microtime(true);
        
        $qb = $this->itemRepository->createQueryBuilder('ci');
        $qb->where('ci.customObject = :object')
            ->andWhere('ci.name LIKE :search')
            ->setParameter('object', $this->customObject)
            ->setParameter('search', '%Test%')
            ->orderBy('ci.dateAdded', 'DESC')
            ->setMaxResults(50);
        
        $items = $qb->getQuery()->getResult();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(self::FILTER_THRESHOLD_MS, $duration,
            "Filtered query took {$duration}ms, expected < " . self::FILTER_THRESHOLD_MS . "ms");
    }

    public function testJoinQueryPerformance(): void
    {
        $this->createTestItems(100);
        
        $startTime = microtime(true);
        
        $qb = $this->itemRepository->createQueryBuilder('ci');
        $qb->leftJoin('ci.customFieldValues', 'cfv')
            ->leftJoin('cfv.customField', 'cf')
            ->where('ci.customObject = :object')
            ->setParameter('object', $this->customObject)
            ->setMaxResults(20);
        
        $items = $qb->getQuery()->getResult();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(self::FILTER_THRESHOLD_MS, $duration,
            "Join query took {$duration}ms, expected < " . self::FILTER_THRESHOLD_MS . "ms");
    }

    public function testCountQueryPerformance(): void
    {
        $this->createTestItems(1000);
        
        $startTime = microtime(true);
        
        $qb = $this->itemRepository->createQueryBuilder('ci');
        $qb->select('COUNT(ci.id)')
            ->where('ci.customObject = :object')
            ->setParameter('object', $this->customObject);
        
        $count = (int)$qb->getQuery()->getSingleScalarResult();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(50, $duration,
            "Count query took {$duration}ms, expected < 50ms");
        $this->assertEquals(1000, $count);
    }

    public function testSearchQueryPerformance(): void
    {
        $this->createTestItems(300);
        
        $searchTerms = ['Test', 'Item', 'Product', 'Name'];
        
        foreach ($searchTerms as $term) {
            $startTime = microtime(true);
            
            $qb = $this->itemRepository->createQueryBuilder('ci');
            $qb->where('ci.customObject = :object')
                ->andWhere('ci.name LIKE :search OR ci.language LIKE :search')
                ->setParameter('object', $this->customObject)
                ->setParameter('search', "%{$term}%")
                ->setMaxResults(50);
            
            $items = $qb->getQuery()->getResult();
            
            $duration = (microtime(true) - $startTime) * 1000;
            
            $this->assertLessThan(self::FILTER_THRESHOLD_MS, $duration,
                "Search query for '{$term}' took {$duration}ms, expected < " . self::FILTER_THRESHOLD_MS . "ms");
        }
    }

    public function testBatchUpdatePerformance(): void
    {
        $items = $this->createTestItems(100);
        
        $startTime = microtime(true);
        
        $qb = $this->em->createQueryBuilder();
        $qb->update(CustomItem::class, 'ci')
            ->set('ci.language', ':lang')
            ->where('ci.customObject = :object')
            ->setParameter('lang', 'en')
            ->setParameter('object', $this->customObject);
        
        $qb->getQuery()->execute();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(200, $duration,
            "Batch update took {$duration}ms, expected < 200ms");
    }

    public function testBatchDeletePerformance(): void
    {
        $this->createTestItems(50);
        
        $startTime = microtime(true);
        
        $qb = $this->em->createQueryBuilder();
        $qb->delete(CustomItem::class, 'ci')
            ->where('ci.customObject = :object')
            ->andWhere('ci.id > :minId')
            ->setParameter('object', $this->customObject)
            ->setParameter('minId', 25);
        
        $qb->getQuery()->execute();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(100, $duration,
            "Batch delete took {$duration}ms, expected < 100ms");
    }

    public function testComplexFilterQueryPerformance(): void
    {
        $this->createTestItems(200);
        
        $startTime = microtime(true);
        
        $qb = $this->itemRepository->createQueryBuilder('ci');
        $qb->where('ci.customObject = :object')
            ->andWhere('ci.dateAdded >= :startDate')
            ->andWhere('ci.dateAdded <= :endDate')
            ->andWhere('ci.name LIKE :search')
            ->setParameter('object', $this->customObject)
            ->setParameter('startDate', new \DateTime('-30 days'))
            ->setParameter('endDate', new \DateTime())
            ->setParameter('search', '%Item%')
            ->orderBy('ci.dateAdded', 'DESC')
            ->setMaxResults(25);
        
        $items = $qb->getQuery()->getResult();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(self::FILTER_THRESHOLD_MS, $duration,
            "Complex filter query took {$duration}ms, expected < " . self::FILTER_THRESHOLD_MS . "ms");
    }

    public function testAggregationQueryPerformance(): void
    {
        $this->createTestItems(500);
        
        $startTime = microtime(true);
        
        $qb = $this->itemRepository->createQueryBuilder('ci');
        $qb->select('COUNT(ci.id) as total, ci.language')
            ->where('ci.customObject = :object')
            ->setParameter('object', $this->customObject)
            ->groupBy('ci.language');
        
        $results = $qb->getQuery()->getResult();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(100, $duration,
            "Aggregation query took {$duration}ms, expected < 100ms");
    }

    public function testRelationshipQueryPerformance(): void
    {
        $items = $this->createTestItems(100);
        
        // Create contacts and link them
        for ($i = 0; $i < 50; $i++) {
            $contact = new \Mautic\LeadBundle\Entity\Lead();
            $contact->setEmail("test{$i}@example.com");
            $this->em->persist($contact);
            
            $xref = new \MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefContact(
                $items[$i],
                $contact
            );
            $this->em->persist($xref);
        }
        $this->em->flush();
        
        $startTime = microtime(true);
        
        $qb = $this->em->createQueryBuilder();
        $qb->select('ci, xref, c')
            ->from(CustomItem::class, 'ci')
            ->leftJoin('ci.xrefContact', 'xref')
            ->leftJoin('xref.contact', 'c')
            ->where('ci.customObject = :object')
            ->setParameter('object', $this->customObject)
            ->setMaxResults(20);
        
        $results = $qb->getQuery()->getResult();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(200, $duration,
            "Relationship query took {$duration}ms, expected < 200ms");
    }

    public function testIndexEfficiency(): void
    {
        $this->createTestItems(1000);
        
        // Query should use index on customObject
        $startTime = microtime(true);
        
        $qb = $this->itemRepository->createQueryBuilder('ci');
        $qb->where('ci.customObject = :object')
            ->setParameter('object', $this->customObject)
            ->setMaxResults(1);
        
        $item = $qb->getQuery()->getOneOrNullResult();
        
        $duration = (microtime(true) - $startTime) * 1000;
        
        $this->assertLessThan(10, $duration,
            "Indexed query took {$duration}ms, expected < 10ms (indicates index not used)");
    }

    public function testNPlusOneQueryPrevention(): void
    {
        $items = $this->createTestItems(20);
        
        // Enable query logging
        $logger = new \Doctrine\DBAL\Logging\DebugStack();
        $this->em->getConnection()->getConfiguration()->setSQLLogger($logger);
        
        // Fetch items with eager loading
        $qb = $this->itemRepository->createQueryBuilder('ci');
        $qb->leftJoin('ci.customFieldValues', 'cfv')
            ->addSelect('cfv')
            ->where('ci.customObject = :object')
            ->setParameter('object', $this->customObject)
            ->setMaxResults(20);
        
        $results = $qb->getQuery()->getResult();
        
        // Access related data
        foreach ($results as $item) {
            $values = $item->getCustomFieldValues();
            $count = count($values);
        }
        
        // Should be 1 query (eager loading) not 21 (1 + N)
        $queryCount = count($logger->queries);
        
        $this->assertLessThan(5, $queryCount,
            "N+1 detected: {$queryCount} queries executed, expected < 5 with eager loading");
        
        $this->em->getConnection()->getConfiguration()->setSQLLogger(null);
    }

    public function testCacheHitPerformance(): void
    {
        $item = $this->createTestItems(1)[0];
        
        // First query (cache miss)
        $startTime = microtime(true);
        $result1 = $this->itemRepository->find($item->getId());
        $duration1 = (microtime(true) - $startTime) * 1000;
        
        $this->em->clear(); // Clear entity manager
        
        // Second query (should be faster if caching works)
        $startTime = microtime(true);
        $result2 = $this->itemRepository->find($item->getId());
        $duration2 = (microtime(true) - $startTime) * 1000;
        
        $this->assertNotNull($result1);
        $this->assertNotNull($result2);
        
        // Both should be fast, but this tests query is optimized
        $this->assertLessThan(50, $duration1);
        $this->assertLessThan(50, $duration2);
    }

    private function createCustomObjectWithFields(): CustomObject
    {
        $customObject = new CustomObject();
        $customObject->setName('Performance Test Object');
        $customObject->setAlias('perf_test_' . uniqid());
        $customObject->setLanguage('en');
        
        $this->em->persist($customObject);
        $this->em->flush();
        
        // Create some fields
        $field = new CustomField();
        $field->setCustomObject($customObject);
        $field->setLabel('Name');
        $field->setAlias('name');
        $field->setType('text');
        
        $this->em->persist($field);
        $this->em->flush();
        
        return $customObject;
    }

    private function createTestItems(int $count): array
    {
        $items = [];
        
        for ($i = 0; $i < $count; $i++) {
            $item = new CustomItem($this->customObject);
            $item->setName("Test Item {$i}");
            $item->setLanguage('en');
            $item->setDateAdded(new \DateTime("-{$i} minutes"));
            
            $this->em->persist($item);
            $items[] = $item;
            
            // Flush in batches to avoid memory issues
            if (($i + 1) % 100 === 0) {
                $this->em->flush();
            }
        }
        
        $this->em->flush();
        
        return $items;
    }
}
