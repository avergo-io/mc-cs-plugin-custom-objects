<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Psr\Log\LoggerInterface;

/**
 * Monitor memory usage for long-running background jobs.
 */
class MemoryMonitor
{
    private LoggerInterface $logger;
    private int $memoryLimitBytes;
    private float $warningThreshold;
    private int $checkInterval;
    private int $lastCheckMemory = 0;
    private int $startMemory = 0;
    
    /**
     * @param LoggerInterface $logger
     * @param int $memoryLimitMB Memory limit in megabytes (default: 512)
     * @param float $warningThreshold Percentage threshold for warnings (0.0-1.0, default: 0.8 = 80%)
     * @param int $checkInterval Check memory every N iterations (default: 100)
     */
    public function __construct(
        LoggerInterface $logger,
        int $memoryLimitMB = 512,
        float $warningThreshold = 0.8,
        int $checkInterval = 100
    ) {
        $this->logger = $logger;
        $this->memoryLimitBytes = $memoryLimitMB * 1024 * 1024;
        $this->warningThreshold = max(0.0, min(1.0, $warningThreshold));
        $this->checkInterval = max(1, $checkInterval);
    }
    
    /**
     * Mark the start of a monitored operation.
     */
    public function start(string $operationName): void
    {
        $this->startMemory = memory_get_usage(true);
        
        $this->logger->info('Memory monitoring started', [
            'operation' => $operationName,
            'start_memory_mb' => $this->formatBytes($this->startMemory),
            'limit_mb' => $this->formatBytes($this->memoryLimitBytes),
        ]);
    }
    
    /**
     * Check memory usage and log if approaching limits.
     * 
     * @param int $iteration Current iteration number (for interval checking)
     * @param string|null $context Additional context for logging
     * @return bool True if memory is within safe limits, false if approaching limit
     */
    public function check(int $iteration, ?string $context = null): bool
    {
        // Only check every N iterations for performance
        if ($iteration % $this->checkInterval !== 0) {
            return true;
        }
        
        $currentMemory = memory_get_usage(true);
        $peakMemory = memory_get_peak_usage(true);
        $memoryDelta = $currentMemory - $this->lastCheckMemory;
        $usagePercentage = $currentMemory / $this->memoryLimitBytes;
        
        $logContext = [
            'iteration' => $iteration,
            'current_memory_mb' => $this->formatBytes($currentMemory),
            'peak_memory_mb' => $this->formatBytes($peakMemory),
            'delta_mb' => $this->formatBytes($memoryDelta),
            'usage_percentage' => round($usagePercentage * 100, 2) . '%',
        ];
        
        if ($context) {
            $logContext['context'] = $context;
        }
        
        // Check if approaching limit
        if ($usagePercentage >= $this->warningThreshold) {
            $this->logger->warning('Memory usage approaching limit', $logContext);
            $this->lastCheckMemory = $currentMemory;
            return false;
        }
        
        // Check if memory is growing rapidly (more than 50MB since last check)
        if ($memoryDelta > (50 * 1024 * 1024)) {
            $this->logger->warning('Rapid memory growth detected', $logContext);
        } else {
            $this->logger->debug('Memory check', $logContext);
        }
        
        $this->lastCheckMemory = $currentMemory;
        return true;
    }
    
    /**
     * Check if we should trigger garbage collection.
     * 
     * @return bool True if GC was triggered
     */
    public function checkAndCollectGarbage(): bool
    {
        $currentMemory = memory_get_usage(true);
        $usagePercentage = $currentMemory / $this->memoryLimitBytes;
        
        // Trigger GC if above 70% memory usage
        if ($usagePercentage >= 0.7) {
            $memoryBefore = $currentMemory;
            
            // Force garbage collection
            gc_collect_cycles();
            
            $memoryAfter = memory_get_usage(true);
            $freed = $memoryBefore - $memoryAfter;
            
            $this->logger->info('Garbage collection triggered', [
                'memory_before_mb' => $this->formatBytes($memoryBefore),
                'memory_after_mb' => $this->formatBytes($memoryAfter),
                'freed_mb' => $this->formatBytes($freed),
            ]);
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Get current memory usage information.
     * 
     * @return array<string, mixed>
     */
    public function getMemoryInfo(): array
    {
        $currentMemory = memory_get_usage(true);
        $peakMemory = memory_get_peak_usage(true);
        
        return [
            'current_bytes' => $currentMemory,
            'current_mb' => round($currentMemory / (1024 * 1024), 2),
            'peak_bytes' => $peakMemory,
            'peak_mb' => round($peakMemory / (1024 * 1024), 2),
            'limit_bytes' => $this->memoryLimitBytes,
            'limit_mb' => round($this->memoryLimitBytes / (1024 * 1024), 2),
            'usage_percentage' => round(($currentMemory / $this->memoryLimitBytes) * 100, 2),
        ];
    }
    
    /**
     * Check if memory limit has been exceeded.
     */
    public function isMemoryLimitExceeded(): bool
    {
        $currentMemory = memory_get_usage(true);
        return $currentMemory >= $this->memoryLimitBytes;
    }
    
    /**
     * Log final memory statistics.
     */
    public function end(string $operationName): void
    {
        $finalMemory = memory_get_usage(true);
        $peakMemory = memory_get_peak_usage(true);
        $totalUsed = $finalMemory - $this->startMemory;
        
        $this->logger->info('Memory monitoring ended', [
            'operation' => $operationName,
            'start_memory_mb' => $this->formatBytes($this->startMemory),
            'final_memory_mb' => $this->formatBytes($finalMemory),
            'peak_memory_mb' => $this->formatBytes($peakMemory),
            'total_used_mb' => $this->formatBytes($totalUsed),
        ]);
    }
    
    /**
     * Format bytes to human-readable string.
     */
    private function formatBytes(int $bytes): string
    {
        $mb = $bytes / (1024 * 1024);
        return round($mb, 2) . ' MB';
    }
}
