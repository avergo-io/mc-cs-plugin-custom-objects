<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Service;

use MauticPlugin\CustomObjectsBundle\Service\QueryPerformanceLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class QueryPerformanceLoggerTest extends TestCase
{
    public function testLogQueryPerformanceLogsSlowQueries(): void
    {
        $mockLogger = $this->createMock(LoggerInterface::class);
        
        // Expect warning log for slow query
        $mockLogger->expects($this->once())
            ->method('warning')
            ->with(
                $this->stringContains('Slow custom object query detected'),
                $this->callback(function ($context) {
                    return isset($context['execution_time_ms'])
                        && isset($context['query_type'])
                        && isset($context['custom_object_id'])
                        && $context['execution_time_ms'] === 2500.0
                        && $context['query_type'] === 'segment_filter';
                })
            );
        
        $logger = new QueryPerformanceLogger($mockLogger, 1000);
        
        $logger->logQueryPerformance(
            'segment_filter',
            2500.0,
            42
        );
    }

    public function testLogQueryPerformanceDoesNotLogFastQueries(): void
    {
        $mockLogger = $this->createMock(LoggerInterface::class);
        
        // Should not log fast queries
        $mockLogger->expects($this->never())
            ->method('warning');
        
        $logger = new QueryPerformanceLogger($mockLogger, 1000);
        
        $logger->logQueryPerformance(
            'segment_filter',
            500.0, // Under threshold
            42
        );
    }

    public function testLogQueryPerformanceWithAdditionalContext(): void
    {
        $mockLogger = $this->createMock(LoggerInterface::class);
        
        $mockLogger->expects($this->once())
            ->method('warning')
            ->with(
                $this->anything(),
                $this->callback(function ($context) {
                    return isset($context['segment_id'])
                        && isset($context['filter_count'])
                        && $context['segment_id'] === 123
                        && $context['filter_count'] === 5;
                })
            );
        
        $logger = new QueryPerformanceLogger($mockLogger, 1000);
        
        $logger->logQueryPerformance(
            'segment_filter',
            1500.0,
            42,
            [
                'segment_id' => 123,
                'filter_count' => 5,
            ]
        );
    }

    public function testLogQueryPerformanceHandlesNullCustomObjectId(): void
    {
        $mockLogger = $this->createMock(LoggerInterface::class);
        
        $mockLogger->expects($this->once())
            ->method('warning')
            ->with(
                $this->anything(),
                $this->callback(function ($context) {
                    return $context['custom_object_id'] === null;
                })
            );
        
        $logger = new QueryPerformanceLogger($mockLogger, 1000);
        
        $logger->logQueryPerformance(
            'generic_query',
            1500.0,
            null
        );
    }

    public function testCustomThreshold(): void
    {
        $mockLogger = $this->createMock(LoggerInterface::class);
        
        // With 5000ms threshold, 3000ms should not log
        $mockLogger->expects($this->never())
            ->method('warning');
        
        $logger = new QueryPerformanceLogger($mockLogger, 5000);
        
        $logger->logQueryPerformance(
            'segment_filter',
            3000.0,
            42
        );
    }

    public function testLogQueryPerformanceEdgeCaseExactThreshold(): void
    {
        $mockLogger = $this->createMock(LoggerInterface::class);
        
        // At exactly the threshold, should not log (only > threshold)
        $mockLogger->expects($this->never())
            ->method('warning');
        
        $logger = new QueryPerformanceLogger($mockLogger, 1000);
        
        $logger->logQueryPerformance(
            'segment_filter',
            1000.0, // Exactly at threshold
            42
        );
    }

    public function testLogQueryPerformanceVerySlowQuery(): void
    {
        $mockLogger = $this->createMock(LoggerInterface::class);
        
        $mockLogger->expects($this->once())
            ->method('warning')
            ->with(
                $this->anything(),
                $this->callback(function ($context) {
                    return $context['execution_time_ms'] === 30000.0;
                })
            );
        
        $logger = new QueryPerformanceLogger($mockLogger, 1000);
        
        $logger->logQueryPerformance(
            'segment_filter',
            30000.0, // 30 seconds
            42
        );
    }
}
