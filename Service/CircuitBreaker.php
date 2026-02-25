<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\AdapterInterface;

class CircuitBreaker
{
    private const STATE_CLOSED = 'closed';      // Normal operation
    private const STATE_OPEN = 'open';          // Circuit tripped
    private const STATE_HALF_OPEN = 'half_open'; // Testing if recovered
    
    private AdapterInterface $cache;
    private LoggerInterface $logger;
    private int $failureThreshold;
    private int $timeout;
    private int $retryTimeout;
    
    public function __construct(
        AdapterInterface $cache,
        LoggerInterface $logger,
        int $failureThreshold = 5,
        int $timeout = 30,
        int $retryTimeout = 60
    ) {
        $this->cache = $cache;
        $this->logger = $logger;
        $this->failureThreshold = $failureThreshold;
        $this->timeout = $timeout;
        $this->retryTimeout = $retryTimeout;
    }
    
    /**
     * Execute a callable with circuit breaker protection.
     *
     * @template T
     * @param callable(): T $callback
     * @param string $service Service identifier (e.g., 'segment_query')
     * @return T|null Returns null if circuit is open
     * @throws \Exception If callback fails and circuit is closed
     */
    public function execute(callable $callback, string $service)
    {
        $state = $this->getState($service);
        
        if ($state === self::STATE_OPEN) {
            if ($this->shouldAttemptReset($service)) {
                $this->setState($service, self::STATE_HALF_OPEN);
            } else {
                $this->logger->warning('Circuit breaker is OPEN', [
                    'service' => $service,
                    'failure_count' => $this->getFailureCount($service),
                ]);
                return null; // Fail fast
            }
        }
        
        try {
            $result = $callback();
            $this->recordSuccess($service);
            return $result;
        } catch (\Exception $e) {
            $this->recordFailure($service, $e);
            
            if ($this->getFailureCount($service) >= $this->failureThreshold) {
                $this->trip($service);
            }
            
            throw $e;
        }
    }
    
    /**
     * Check if circuit is in a state that allows execution.
     */
    public function isAvailable(string $service): bool
    {
        $state = $this->getState($service);
        return $state !== self::STATE_OPEN || $this->shouldAttemptReset($service);
    }
    
    /**
     * Manually trip the circuit (e.g., from kill switch).
     */
    public function trip(string $service): void
    {
        $this->setState($service, self::STATE_OPEN);
        $this->logger->error('Circuit breaker TRIPPED', [
            'service' => $service,
            'failure_count' => $this->getFailureCount($service),
        ]);
    }
    
    /**
     * Manually reset the circuit.
     */
    public function reset(string $service): void
    {
        $this->setState($service, self::STATE_CLOSED);
        $this->cache->deleteItem($this->getFailureCountKey($service));
        $this->cache->deleteItem($this->getLastFailureTimeKey($service));
        
        $this->logger->info('Circuit breaker RESET', ['service' => $service]);
    }
    
    private function getState(string $service): string
    {
        $item = $this->cache->getItem($this->getStateKey($service));
        return $item->isHit() ? $item->get() : self::STATE_CLOSED;
    }
    
    private function setState(string $service, string $state): void
    {
        $item = $this->cache->getItem($this->getStateKey($service));
        $item->set($state);
        $item->expiresAfter($this->retryTimeout);
        $this->cache->save($item);
    }
    
    private function getFailureCount(string $service): int
    {
        $item = $this->cache->getItem($this->getFailureCountKey($service));
        return $item->isHit() ? $item->get() : 0;
    }
    
    private function recordSuccess(string $service): void
    {
        if ($this->getState($service) === self::STATE_HALF_OPEN) {
            $this->reset($service);
        } else {
            // Reduce failure count on success (gradual recovery)
            $count = max(0, $this->getFailureCount($service) - 1);
            $item = $this->cache->getItem($this->getFailureCountKey($service));
            $item->set($count);
            $item->expiresAfter(300); // 5 minutes
            $this->cache->save($item);
        }
    }
    
    private function recordFailure(string $service, \Exception $e): void
    {
        $count = $this->getFailureCount($service) + 1;
        
        $item = $this->cache->getItem($this->getFailureCountKey($service));
        $item->set($count);
        $item->expiresAfter(300);
        $this->cache->save($item);
        
        $item = $this->cache->getItem($this->getLastFailureTimeKey($service));
        $item->set(time());
        $item->expiresAfter($this->retryTimeout);
        $this->cache->save($item);
        
        $this->logger->warning('Circuit breaker failure recorded', [
            'service' => $service,
            'failure_count' => $count,
            'exception' => $e->getMessage(),
        ]);
    }
    
    private function shouldAttemptReset(string $service): bool
    {
        $item = $this->cache->getItem($this->getLastFailureTimeKey($service));
        
        if (!$item->isHit()) {
            return true;
        }
        
        $lastFailureTime = $item->get();
        return (time() - $lastFailureTime) >= $this->retryTimeout;
    }
    
    private function getStateKey(string $service): string
    {
        return "circuit_breaker.{$service}.state";
    }
    
    private function getFailureCountKey(string $service): string
    {
        return "circuit_breaker.{$service}.failures";
    }
    
    private function getLastFailureTimeKey(string $service): string
    {
        return "circuit_breaker.{$service}.last_failure";
    }
}
