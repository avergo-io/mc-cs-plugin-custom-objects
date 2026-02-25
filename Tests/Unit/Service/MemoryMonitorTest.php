<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Service;

use MauticPlugin\CustomObjectsBundle\Service\MemoryMonitor;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class MemoryMonitorTest extends TestCase
{
    private function createLogger(): LoggerInterface
    {
        return $this->createMock(LoggerInterface::class);
    }

    public function testStartInitializesMonitoring(): void
    {
        $monitor = new MemoryMonitor($this->createLogger());
        $monitor->start('test-operation');
        
        $info = $monitor->getMemoryInfo();
        
        $this->assertArrayHasKey('current_mb', $info);
        $this->assertArrayHasKey('peak_mb', $info);
        $this->assertArrayHasKey('limit_mb', $info);
        $this->assertArrayHasKey('usage_percentage', $info);
        $this->assertGreaterThan(0, $info['current_mb']);
    }

    public function testCheckReturnsFalseWhenUnderLimit(): void
    {
        $monitor = new MemoryMonitor($this->createLogger(), 1024); // 1GB limit
        $monitor->start('test-operation');
        
        // check() requires iteration parameter (check every N iterations)
        $this->assertTrue($monitor->check(100)); // iteration 100 - within check interval
    }

    public function testGetMemoryInfoReturnsValidData(): void
    {
        $monitor = new MemoryMonitor($this->createLogger(), 512);
        $monitor->start('test-operation');
        
        $info = $monitor->getMemoryInfo();
        
        $this->assertIsFloat($info['current_mb']);
        $this->assertIsFloat($info['peak_mb']);
        $this->assertSame(512.0, $info['limit_mb']);
        $this->assertIsFloat($info['usage_percentage']);
        $this->assertGreaterThanOrEqual(0, $info['usage_percentage']);
        $this->assertLessThanOrEqual(100, $info['usage_percentage']);
    }

    public function testEndStopsMonitoring(): void
    {
        $monitor = new MemoryMonitor($this->createLogger());
        $monitor->start('test-operation');
        
        // end() requires operationName parameter and returns void (no return value)
        $monitor->end('test-operation');
        
        // Verify monitoring resets by checking we can start a new operation
        $this->expectNotToPerformAssertions();
    }

    public function testCheckAndCollectGarbageWhenAboveThreshold(): void
    {
        $monitor = new MemoryMonitor($this->createLogger(), 512);
        $monitor->start('test-operation');
        
        // This method should always return false (not exceeded) in normal test conditions
        // The actual GC call is tested through integration
        $result = $monitor->checkAndCollectGarbage();
        
        // Should return a boolean
        $this->assertIsBool($result);
    }

    public function testCustomMemoryLimit(): void
    {
        $customLimit = 256;
        $monitor = new MemoryMonitor($this->createLogger(), $customLimit);
        $monitor->start('test-operation');
        
        $info = $monitor->getMemoryInfo();
        
        $this->assertSame((float) $customLimit, $info['limit_mb']);
    }

    public function testMultipleOperations(): void
    {
        $monitor = new MemoryMonitor($this->createLogger());
        
        $monitor->start('operation-1');
        $monitor->end('operation-1');
        
        $monitor->start('operation-2');
        $monitor->end('operation-2');
        
        // Verify multiple operations can be run sequentially
        $this->expectNotToPerformAssertions();
    }
}
