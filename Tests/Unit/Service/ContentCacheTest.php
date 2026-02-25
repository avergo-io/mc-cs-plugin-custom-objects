<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Service;

use MauticPlugin\CustomObjectsBundle\Service\ContentCache;
use PHPUnit\Framework\TestCase;

class ContentCacheTest extends TestCase
{
    private ContentCache $cache;
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/co_cache_test_' . uniqid();
        $this->cache = new ContentCache($this->tempDir);
    }

    protected function tearDown(): void
    {
        $dir = $this->tempDir . DIRECTORY_SEPARATOR . 'custom_objects_content';
        if (is_dir($dir)) {
            array_map('unlink', glob($dir . '/*'));
            @rmdir($dir);
        }
        @rmdir($this->tempDir);
    }

    public function testSetAndGet(): void
    {
        $key = ContentCache::buildKey('test', 'value');
        $this->cache->set($key, 'Hello World');

        $result = $this->cache->get($key, 3600);
        $this->assertSame('Hello World', $result);
    }

    public function testGetReturnsNullForMissingKey(): void
    {
        $result = $this->cache->get('nonexistent', 3600);
        $this->assertNull($result);
    }

    public function testBuildKeyIsConsistent(): void
    {
        $key1 = ContentCache::buildKey('a', 'b', 'c');
        $key2 = ContentCache::buildKey('a', 'b', 'c');
        $this->assertSame($key1, $key2);
    }

    public function testBuildKeyDiffersForDifferentInputs(): void
    {
        $key1 = ContentCache::buildKey('a', 'b');
        $key2 = ContentCache::buildKey('a', 'c');
        $this->assertNotSame($key1, $key2);
    }

    public function testPurgeAll(): void
    {
        $this->cache->set(ContentCache::buildKey('one'), 'value1');
        $this->cache->set(ContentCache::buildKey('two'), 'value2');

        $count = $this->cache->purgeAll();
        $this->assertSame(2, $count);

        $this->assertNull($this->cache->get(ContentCache::buildKey('one'), 3600));
        $this->assertNull($this->cache->get(ContentCache::buildKey('two'), 3600));
    }

    public function testSetWithManifest(): void
    {
        $key = ContentCache::buildKey('manifest_test');
        $this->cache->setWithManifest($key, 'content', 'test source');

        $this->assertSame('content', $this->cache->get($key, 3600));
    }

    public function testPurgeByPattern(): void
    {
        $key = ContentCache::buildKey('pattern_test');
        $this->cache->setWithManifest($key, 'content', 'email@example.com data');

        $count = $this->cache->purgeByPattern('email@example.com');
        $this->assertSame(1, $count);

        $this->assertNull($this->cache->get($key, 3600));
    }
}
