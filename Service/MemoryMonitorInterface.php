<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

/**
 * Memory monitoring interface for tracking memory usage in long-running operations.
 */
interface MemoryMonitorInterface
{
    /**
     * Start monitoring an operation.
     */
    public function start(string $operation): void;

    /**
     * Check if memory limit has been exceeded.
     *
     * @return bool True if limit exceeded
     */
    public function check(): bool;

    /**
     * Check memory and trigger garbage collection if above threshold.
     *
     * @return bool True if limit exceeded even after GC
     */
    public function checkAndCollectGarbage(): bool;

    /**
     * Get current memory usage information.
     *
     * @return array{current_mb: float, peak_mb: float, limit_mb: float, percent_used: float}
     */
    public function getMemoryInfo(): array;

    /**
     * End monitoring and return summary.
     *
     * @return array{operation: string, peak_memory_mb: float, duration_seconds: float}
     */
    public function end(): array;
}
