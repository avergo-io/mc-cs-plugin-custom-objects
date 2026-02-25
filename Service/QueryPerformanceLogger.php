<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\Stopwatch\Stopwatch;

class QueryPerformanceLogger
{
    private LoggerInterface $logger;
    private Stopwatch $stopwatch;
    private float $slowQueryThresholdMs; // milliseconds
    private bool $enabled;
    
    public function __construct(
        LoggerInterface $logger,
        float $slowQueryThresholdMs = 1000.0,
        bool $enabled = false
    ) {
        $this->logger = $logger;
        $this->stopwatch = new Stopwatch();
        $this->slowQueryThresholdMs = $slowQueryThresholdMs;
        $this->enabled = $enabled;
    }
    
    /**
     * Start timing a query.
     */
    public function startQuery(string $queryId, array $context = []): void
    {
        if (!$this->enabled) {
            return;
        }
        
        $this->stopwatch->start($queryId);
        $this->logger->debug('Query started', array_merge(['query_id' => $queryId], $context));
    }
    
    /**
     * Stop timing and log if slow.
     */
    public function stopQuery(string $queryId, array $context = []): float
    {
        if (!$this->enabled) {
            return 0.0;
        }
        
        $event = $this->stopwatch->stop($queryId);
        $durationSeconds = $event->getDuration() / 1000;
        
        $logContext = array_merge([
            'query_id' => $queryId,
            'duration_ms' => $event->getDuration(),
            'duration_seconds' => $durationSeconds,
            'memory_bytes' => $event->getMemory(),
        ], $context);
        
        if ($event->getDuration() > $this->slowQueryThresholdMs) {
            $this->logger->warning('Slow query detected', $logContext);
        } else {
            $this->logger->debug('Query completed', $logContext);
        }
        
        return $durationSeconds;
    }
    
    /**
     * Execute callable and log performance.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function logQuery(string $queryId, callable $callback, array $context = [])
    {
        // Fast path: if disabled, skip all overhead
        if (!$this->enabled) {
            return $callback();
        }
        
        $this->startQuery($queryId, $context);
        
        try {
            $result = $callback();
            $this->stopQuery($queryId, array_merge($context, ['status' => 'success']));
            return $result;
        } catch (\Exception $e) {
            $this->stopQuery($queryId, array_merge($context, [
                'status' => 'error',
                'error' => $e->getMessage(),
            ]));
            throw $e;
        }
    }
    
    /**
     * Log query performance with pre-measured execution time.
     *
     * This method is used when execution time has already been measured externally.
     * Unlike startQuery/stopQuery/logQuery, this method ignores the enabled flag
     * and always logs performance data when called directly.
     *
     * @param string $queryType Type of query (e.g., 'segment_filter', 'generic_query')
     * @param float $executionTimeMs Execution time in milliseconds
     * @param int|null $customObjectId Optional custom object ID for context
     * @param array<string, mixed> $context Additional context data
     */
    public function logQueryPerformance(
        string $queryType,
        float $executionTimeMs,
        ?int $customObjectId = null,
        array $context = []
    ): void {
        $logContext = array_merge([
            'query_type' => $queryType,
            'execution_time_ms' => $executionTimeMs,
        ], $context);
        
        if ($customObjectId !== null) {
            $logContext['custom_object_id'] = $customObjectId;
        }
        
        // Compare execution time (ms) with threshold (both in milliseconds)
        if ($executionTimeMs > $this->slowQueryThresholdMs) {
            $this->logger->warning('Slow custom object query detected', $logContext);
        }
    }
}
