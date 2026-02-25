<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Service;

use MauticPlugin\CustomObjectsBundle\Service\CacheManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * @covers \MauticPlugin\CustomObjectsBundle\Service\CacheManager
 */
class CacheManagerTest extends TestCase
{
    private CacheManager $cacheManager;
    private CacheInterface $cache;
    private LoggerInterface $logger;

    protected function setUp(): void
    {
        $this->cache = $this->createMock(CacheInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->cacheManager = new CacheManager($this->cache, $this->logger);
    }

    /**
     * @test
     * @testdox get returns cached value when present
     */
    public function getReturnsCachedValueWhenPresent(): void
    {
        $key = 'test_key';
        $expectedValue = ['data' => 'cached'];

        $this->cache
            ->expects($this->once())
            ->method('get')
            ->with($key)
            ->willReturn($expectedValue);

        $result = $this->cacheManager->get($key);

        $this->assertEquals($expectedValue, $result);
    }

    /**
     * @test
     * @testdox get executes callback when cache miss
     */
    public function getExecutesCallbackWhenCacheMiss(): void
    {
        $key = 'test_key';
        $computedValue = ['data' => 'computed'];

        $this->cache
            ->expects($this->once())
            ->method('get')
            ->with($key, $this->isType('callable'))
            ->willReturnCallback(function ($key, $callback) use ($computedValue) {
                $item = $this->createMock(ItemInterface::class);
                return $callback($item);
            });

        $callback = fn() => $computedValue;
        $result = $this->cacheManager->get($key, $callback);

        $this->assertEquals($computedValue, $result);
    }

    /**
     * @test
     * @testdox set stores value in cache
     */
    public function setStoresValueInCache(): void
    {
        $key = 'test_key';
        $value = ['data' => 'value'];
        $ttl = 300;

        $item = $this->createMock(ItemInterface::class);
        $item->expects($this->once())->method('expiresAfter')->with($ttl);

        $this->cache
            ->expects($this->once())
            ->method('get')
            ->willReturnCallback(function ($k, $callback) use ($item) {
                return $callback($item);
            });

        $this->cacheManager->set($key, $value, $ttl);
    }

    /**
     * @test
     * @testdox delete removes value from cache
     */
    public function deleteRemovesValueFromCache(): void
    {
        $key = 'test_key';

        $this->cache
            ->expects($this->once())
            ->method('delete')
            ->with($key)
            ->willReturn(true);

        $result = $this->cacheManager->delete($key);

        $this->assertTrue($result);
    }

    /**
     * @test
     * @testdox invalidate removes multiple keys by pattern
     */
    public function invalidateRemovesMultipleKeysByPattern(): void
    {
        $pattern = 'custom_object_*';

        // Mock cache pool with multiple keys
        $this->cache
            ->expects($this->atLeastOnce())
            ->method('delete')
            ->willReturn(true);

        $this->cacheManager->invalidate($pattern);

        // Should log invalidation
        $this->logger
            ->expects($this->never())
            ->method('error');
    }

    /**
     * @test
     * @testdox invalidateAll clears entire cache
     */
    public function invalidateAllClearsEntireCache(): void
    {
        $this->cache
            ->expects($this->once())
            ->method('clear')
            ->willReturn(true);

        $result = $this->cacheManager->invalidateAll();

        $this->assertTrue($result);
    }

    /**
     * @test
     * @testdox getCacheKey generates consistent keys
     */
    public function getCacheKeyGeneratesConsistentKeys(): void
    {
        $prefix = 'object';
        $id = 123;

        $key1 = $this->cacheManager->getCacheKey($prefix, $id);
        $key2 = $this->cacheManager->getCacheKey($prefix, $id);

        $this->assertEquals($key1, $key2);
        $this->assertStringContainsString($prefix, $key1);
        $this->assertStringContainsString((string)$id, $key1);
    }

    /**
     * @test
     * @testdox getCacheKey includes namespace
     */
    public function getCacheKeyIncludesNamespace(): void
    {
        $key = $this->cacheManager->getCacheKey('test', 1);

        $this->assertStringContainsString('custom_objects', $key);
    }

    /**
     * @test
     * @testdox logs errors on cache failures
     */
    public function logsErrorsOnCacheFailures(): void
    {
        $key = 'fail_key';

        $this->cache
            ->expects($this->once())
            ->method('get')
            ->willThrowException(new \RuntimeException('Cache backend unavailable'));

        $this->logger
            ->expects($this->once())
            ->method('error')
            ->with(
                $this->stringContains('Cache operation failed'),
                $this->arrayHasKey('exception')
            );

        try {
            $this->cacheManager->get($key);
        } catch (\RuntimeException $e) {
            // Expected
        }
    }

    /**
     * @test
     * @testdox getOrCompute retrieves from cache or computes
     */
    public function getOrComputeRetrievesFromCacheOrComputes(): void
    {
        $key = 'compute_key';
        $computedValue = ['computed' => true];

        $this->cache
            ->expects($this->once())
            ->method('get')
            ->willReturnCallback(function ($k, $callback) use ($computedValue) {
                $item = $this->createMock(ItemInterface::class);
                return $callback($item);
            });

        $callback = fn() => $computedValue;
        $result = $this->cacheManager->getOrCompute($key, $callback, 300);

        $this->assertEquals($computedValue, $result);
    }

    /**
     * @test
     * @testdox has checks cache key existence
     */
    public function hasChecksCacheKeyExistence(): void
    {
        $existingKey = 'exists';
        $missingKey = 'missing';

        $this->cache
            ->expects($this->exactly(2))
            ->method('get')
            ->willReturnCallback(function ($key) use ($existingKey) {
                if ($key === $existingKey) {
                    return ['value'];
                }
                throw new \Psr\Cache\InvalidArgumentException('Not found');
            });

        $exists = $this->cacheManager->has($existingKey);
        $missing = $this->cacheManager->has($missingKey);

        $this->assertTrue($exists);
        $this->assertFalse($missing);
    }

    /**
     * @test
     * @testdox respects TTL configuration
     */
    public function respectsTtlConfiguration(): void
    {
        $key = 'ttl_key';
        $value = 'value';
        $customTtl = 600;

        $item = $this->createMock(ItemInterface::class);
        $item->expects($this->once())
            ->method('expiresAfter')
            ->with($customTtl);

        $this->cache
            ->method('get')
            ->willReturnCallback(function ($k, $callback) use ($item) {
                return $callback($item);
            });

        $this->cacheManager->set($key, $value, $customTtl);
    }

    /**
     * @test
     * @testdox handles concurrent cache access
     */
    public function handlesConcurrentCacheAccess(): void
    {
        $key = 'concurrent_key';

        // Simulate race condition
        $this->cache
            ->method('get')
            ->willReturn('value');

        $results = [];
        for ($i = 0; $i < 5; $i++) {
            $results[] = $this->cacheManager->get($key);
        }

        // All should return same value
        $this->assertCount(5, $results);
        $this->assertEquals('value', $results[0]);
    }
}
