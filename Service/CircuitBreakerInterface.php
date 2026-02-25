<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

/**
 * Circuit Breaker pattern interface for preventing cascade failures.
 */
interface CircuitBreakerInterface
{
    /**
     * Record a successful operation.
     */
    public function recordSuccess(string $operation): void;

    /**
     * Record a failed operation.
     */
    public function recordFailure(string $operation): void;

    /**
     * Check if the circuit is open for a given operation.
     *
     * @return bool True if circuit is open (operation should not proceed)
     */
    public function isOpen(string $operation): bool;

    /**
     * Get the current status of a circuit.
     *
     * @return array{state: string, failure_count: int, opened_at?: int}
     */
    public function getStatus(string $operation): array;

    /**
     * Reset the circuit for a given operation.
     */
    public function reset(string $operation): void;
}
