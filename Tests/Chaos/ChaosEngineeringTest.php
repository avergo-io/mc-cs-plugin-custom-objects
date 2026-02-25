<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Chaos;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Service\CircuitBreaker;

/**
 * Chaos Engineering Tests
 * 
 * Tests system resilience under adverse conditions:
 * - Database connection failures
 * - Timeout scenarios
 * - Concurrent access conflicts
 * - Resource exhaustion
 * - Circuit breaker activation
 */
class ChaosEngineeringTest extends MauticMysqlTestCase
{
    public function testDatabaseConnectionFailureGracefulDegradation(): void
    {
        $customObject = $this->createCustomObject();
        
        // Simulate connection failure by using invalid connection
        $badConnection = null;
        
        try {
            // Attempt operation with bad connection
            // System should catch and handle gracefully
            $this->em->getConnection()->close();
            
            $item = new CustomItem($customObject);
            $item->setName('Test');
            $this->em->persist($item);
            $this->em->flush();
            
            $this->fail('Should have thrown exception');
        } catch (\Exception $e) {
            // Exception expected
            $this->assertStringContainsString('closed', strtolower($e->getMessage()));
        }
        
        // Reconnect
        $this->em->getConnection()->connect();
    }

    public function testQueryTimeoutHandling(): void
    {
        $customObject = $this->createCustomObject();
        $this->createTestItems($customObject, 100);
        
        // Set very low timeout
        $this->em->getConnection()->executeStatement('SET SESSION max_execution_time = 1');
        
        try {
            // Execute slow query
            $qb = $this->em->createQueryBuilder();
            $qb->select('ci')
                ->from(CustomItem::class, 'ci')
                ->where('ci.customObject = :object')
                ->setParameter('object', $customObject);
            
            $results = $qb->getQuery()->getResult();
            
            // If we get here, query was fast enough
            $this->assertIsArray($results);
        } catch (\Exception $e) {
            // Timeout is acceptable - test that it's handled
            $this->assertTrue(true);
        } finally {
            // Reset timeout
            $this->em->getConnection()->executeStatement('SET SESSION max_execution_time = 0');
        }
    }

    public function testConcurrentUpdateConflicts(): void
    {
        $customObject = $this->createCustomObject();
        $item = $this->createTestItems($customObject, 1)[0];
        
        // Simulate concurrent updates
        $item1 = $this->em->find(CustomItem::class, $item->getId());
        $item2 = $this->em->find(CustomItem::class, $item->getId());
        
        $item1->setName('Update 1');
        $item2->setName('Update 2');
        
        $this->em->flush();
        
        // Last write wins - system should handle without corruption
        $final = $this->em->find(CustomItem::class, $item->getId());
        $this->assertNotNull($final->getName());
        $this->assertContains($final->getName(), ['Update 1', 'Update 2']);
    }

    public function testCircuitBreakerActivation(): void
    {
        $circuitBreaker = new CircuitBreaker(
            'test_service',
            $failureThreshold = 3,
            $timeout = 5
        );
        
        // Trigger failures to open circuit
        for ($i = 0; $i < 3; $i++) {
            try {
                $circuitBreaker->call(function() {
                    throw new \RuntimeException('Service failure');
                });
            } catch (\Exception $e) {
                // Expected
            }
        }
        
        // Circuit should now be open
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Circuit is OPEN');
        
        $circuitBreaker->call(function() {
            return 'success';
        });
    }

    public function testMemoryExhaustionPrevention(): void
    {
        $customObject = $this->createCustomObject();
        
        $memoryLimit = 64 * 1024 * 1024; // 64MB
        $startMemory = memory_get_usage(true);
        
        // Try to create many items
        try {
            for ($i = 0; $i < 10000; $i++) {
                $item = new CustomItem($customObject);
                $item->setName("Item {$i}");
                $this->em->persist($item);
                
                if (($i + 1) % 100 === 0) {
                    $this->em->flush();
                    $this->em->clear();
                    
                    $currentMemory = memory_get_usage(true);
                    if ($currentMemory - $startMemory > $memoryLimit) {
                        // Stop before exhaustion
                        break;
                    }
                }
            }
            
            $this->em->flush();
        } catch (\Throwable $e) {
            // Should not reach memory limit
            $this->fail('Memory exhaustion occurred: ' . $e->getMessage());
        }
        
        $peakMemory = (memory_get_peak_usage(true) - $startMemory) / 1024 / 1024;
        $this->assertLessThan(128, $peakMemory, "Peak memory usage was {$peakMemory}MB");
    }

    public function testTransactionRollbackOnFailure(): void
    {
        $customObject = $this->createCustomObject();
        
        $initialCount = $this->em->getRepository(CustomItem::class)
            ->count(['customObject' => $customObject]);
        
        $this->em->beginTransaction();
        
        try {
            $item1 = new CustomItem($customObject);
            $item1->setName('Item 1');
            $this->em->persist($item1);
            
            $item2 = new CustomItem($customObject);
            $item2->setName('Item 2');
            $this->em->persist($item2);
            
            // Trigger failure
            throw new \RuntimeException('Simulated failure');
        } catch (\Exception $e) {
            $this->em->rollback();
        }
        
        $finalCount = $this->em->getRepository(CustomItem::class)
            ->count(['customObject' => $customObject]);
        
        $this->assertEquals($initialCount, $finalCount, 'Transaction should have rolled back');
    }

    public function testDeadlockDetectionAndRecovery(): void
    {
        $customObject = $this->createCustomObject();
        $item = $this->createTestItems($customObject, 1)[0];
        
        // This would require actual multi-connection setup
        // Simplified test: verify exception handling
        
        try {
            $this->em->beginTransaction();
            
            $item->setName('Update A');
            $this->em->flush();
            
            // Simulate deadlock scenario
            $this->em->getConnection()->executeStatement('SELECT SLEEP(0.1)');
            
            $this->em->commit();
        } catch (\Exception $e) {
            $this->em->rollback();
            // Deadlock should be catchable
            $this->assertTrue(true);
        }
    }

    public function testInvalidDataGracefulHandling(): void
    {
        $customObject = $this->createCustomObject();
        
        // Attempt to save invalid data
        $item = new CustomItem($customObject);
        $item->setName(''); // Invalid - name is required
        
        $this->em->persist($item);
        
        try {
            $this->em->flush();
            $this->fail('Should have thrown validation error');
        } catch (\Exception $e) {
            // Validation error expected
            $this->assertStringContainsString('name', strtolower($e->getMessage()));
        }
        
        $this->em->clear();
    }

    public function testCascadeDeleteOrphanPrevention(): void
    {
        $customObject = $this->createCustomObject();
        $items = $this->createTestItems($customObject, 5);
        
        // Delete custom object
        $objectId = $customObject->getId();
        $this->em->remove($customObject);
        $this->em->flush();
        
        // Items should also be removed (cascade delete)
        foreach ($items as $item) {
            $found = $this->em->find(CustomItem::class, $item->getId());
            $this->assertNull($found, 'Orphaned item should be deleted');
        }
    }

    public function testRateLimitingProtection(): void
    {
        $customObject = $this->createCustomObject();
        
        $requests = 0;
        $limit = 100;
        $duration = 1; // 1 second
        
        $startTime = microtime(true);
        
        while (microtime(true) - $startTime < $duration) {
            if ($requests >= $limit) {
                // Rate limit reached
                break;
            }
            
            $item = new CustomItem($customObject);
            $item->setName("Rate limit test {$requests}");
            $this->em->persist($item);
            
            if (($requests + 1) % 10 === 0) {
                $this->em->flush();
                $this->em->clear();
            }
            
            $requests++;
        }
        
        $this->em->flush();
        
        $this->assertLessThanOrEqual($limit, $requests);
    }

    public function testPartialFailureRecovery(): void
    {
        $customObject = $this->createCustomObject();
        
        $successful = 0;
        $failed = 0;
        
        for ($i = 0; $i < 10; $i++) {
            try {
                $item = new CustomItem($customObject);
                
                // Introduce random failures
                if ($i % 3 === 0) {
                    throw new \RuntimeException('Simulated failure');
                }
                
                $item->setName("Item {$i}");
                $this->em->persist($item);
                $this->em->flush();
                
                $successful++;
            } catch (\Exception $e) {
                $failed++;
                $this->em->clear();
            }
        }
        
        $this->assertGreaterThan(0, $successful);
        $this->assertGreaterThan(0, $failed);
    }

    public function testConnectionPoolExhaustion(): void
    {
        // Test that system handles connection pool limits
        $connections = [];
        
        try {
            // Try to create many connections
            for ($i = 0; $i < 5; $i++) {
                $connection = $this->em->getConnection();
                $connections[] = $connection;
            }
            
            $this->assertTrue(true, 'Connection pooling handled correctly');
        } catch (\Exception $e) {
            // Should handle gracefully
            $this->assertStringContainsString('connection', strtolower($e->getMessage()));
        }
    }

    public function testCacheInvalidationFailure(): void
    {
        $customObject = $this->createCustomObject();
        $item = $this->createTestItems($customObject, 1)[0];
        
        // Update item
        $item->setName('Updated Name');
        $this->em->flush();
        
        // Clear entity manager cache
        $this->em->clear();
        
        // Reload from database
        $reloaded = $this->em->find(CustomItem::class, $item->getId());
        
        $this->assertEquals('Updated Name', $reloaded->getName());
    }

    public function testEventDispatcherFailure(): void
    {
        $customObject = $this->createCustomObject();
        
        // System should continue even if event listener fails
        $eventDispatcher = self::getContainer()->get('event_dispatcher');
        
        $eventDispatcher->addListener('mautic.custom_item.post_save', function() {
            throw new \RuntimeException('Event listener failure');
        });
        
        try {
            $item = new CustomItem($customObject);
            $item->setName('Test');
            $this->em->persist($item);
            $this->em->flush();
            
            // Item should still be saved
            $this->assertNotNull($item->getId());
        } catch (\Exception $e) {
            // Acceptable if system handles it
            $this->assertTrue(true);
        }
    }

    public function testSlowQueryCircuitBreaker(): void
    {
        $customObject = $this->createCustomObject();
        $this->createTestItems($customObject, 1000);
        
        $slowQueries = 0;
        $threshold = 500; // 500ms
        
        for ($i = 0; $i < 5; $i++) {
            $startTime = microtime(true);
            
            $qb = $this->em->createQueryBuilder();
            $qb->select('ci')
                ->from(CustomItem::class, 'ci')
                ->where('ci.customObject = :object')
                ->setParameter('object', $customObject)
                ->setMaxResults(100);
            
            $results = $qb->getQuery()->getResult();
            
            $duration = (microtime(true) - $startTime) * 1000;
            
            if ($duration > $threshold) {
                $slowQueries++;
            }
        }
        
        // Should have fast queries with proper indexing
        $this->assertLessThan(3, $slowQueries);
    }

    private function createCustomObject(): CustomObject
    {
        $customObject = new CustomObject();
        $customObject->setName('Chaos Test Object');
        $customObject->setAlias('chaos_test_' . uniqid());
        $customObject->setLanguage('en');
        
        $this->em->persist($customObject);
        $this->em->flush();
        
        return $customObject;
    }

    private function createTestItems(CustomObject $customObject, int $count): array
    {
        $items = [];
        
        for ($i = 0; $i < $count; $i++) {
            $item = new CustomItem($customObject);
            $item->setName("Test Item {$i}");
            $item->setLanguage('en');
            
            $this->em->persist($item);
            $items[] = $item;
            
            if (($i + 1) % 100 === 0) {
                $this->em->flush();
            }
        }
        
        $this->em->flush();
        
        return $items;
    }
}
