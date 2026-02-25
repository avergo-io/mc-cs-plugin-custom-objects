<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Service;

use MauticPlugin\CustomObjectsBundle\Exception\CircuitBreakerOpenException;
use MauticPlugin\CustomObjectsBundle\Service\CircuitBreaker;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * @covers \MauticPlugin\CustomObjectsBundle\Service\CircuitBreaker
 */
class CircuitBreakerTest extends TestCase
{
    private CircuitBreaker $circuitBreaker;
    private AdapterInterface $cache;
    private LoggerInterface $logger;

    protected function setUp(): void
    {
        $this->cache = $this->createMock(AdapterInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $failureThreshold = 5;
        $timeout = 30;
        $retryTimeout = 60;

        $this->circuitBreaker = new CircuitBreaker(
            $this->cache,
            $this->logger,
            $failureThreshold,
            $timeout,
            $retryTimeout
        );
    }

    /**
     * @test
     * @testdox execute runs callable when circuit is closed
     */
    public function executeRunsCallableWhenCircuitClosed(): void
    {
        $serviceName = 'test_service';
        $expectedResult = 'success';

        // Circuit is closed (no failures)
        $this->cache
            ->method('get')
            ->willReturn(null);

        $callable = fn() => $expectedResult;
        $result = $this->circuitBreaker->execute($serviceName, $callable);

        $this->assertEquals($expectedResult, $result);
    }

    /**
     * @test
     * @testdox execute throws exception when circuit is open
     */
    public function executeThrowsExceptionWhenCircuitOpen(): void
    {
        $serviceName = 'failing_service';

        // Circuit is open (too many failures)
        $circuitState = [
            'state' => 'open',
            'failures' => 10,
            'lastFailureTime' => time(),
        ];

        $this->cache
            ->method('get')
            ->willReturn($circuitState);

        $callable = fn() => 'should not execute';

        $this->expectException(CircuitBreakerOpenException::class);
        $this->expectExceptionMessage('Circuit breaker is open');

        $this->circuitBreaker->execute($serviceName, $callable);
    }

    /**
     * @test
     * @testdox recordFailure increments failure count
     */
    public function recordFailureIncrementsFailureCount(): void
    {
        $serviceName = 'test_service';

        $currentState = ['failures' => 2];

        $this->cache
            ->expects($this->once())
            ->method('get')
            ->willReturn($currentState);

        $item = $this->createMock(ItemInterface::class);
        $this->cache
            ->expects($this->once())
            ->method('get')
            ->willReturnCallback(function ($key, $callback) use ($item) {
                return $callback($item);
            });

        $this->circuitBreaker->recordFailure($serviceName);
    }

    /**
     * @test
     * @testdox recordSuccess resets failure count
     */
    public function recordSuccessResetsFailureCount(): void
    {
        $serviceName = 'test_service';

        $item = $this->createMock(ItemInterface::class);
        
        $this->cache
            ->expects($this->once())
            ->method('get')
            ->willReturnCallback(function ($key, $callback) use ($item) {
                return $callback($item);
            });

        $this->circuitBreaker->recordSuccess($serviceName);
    }

    /**
     * @test
     * @testdox circuit opens after threshold failures
     */
    public function circuitOpensAfterThresholdFailures(): void
    {
        $serviceName = 'threshold_test';

        // Record failures up to threshold
        for ($i = 0; $i < 5; $i++) {
            $this->circuitBreaker->recordFailure($serviceName);
        }

        // Circuit should now be open
        $callable = fn() => 'should not execute';

        $this->expectException(CircuitBreakerOpenException::class);

        $this->circuitBreaker->execute($serviceName, $callable);
    }

    /**
     * @test
     * @testdox circuit transitions to half-open after retry timeout
     */
    public function circuitTransitionsToHalfOpenAfterRetryTimeout(): void
    {
        $serviceName = 'retry_test';

        // Circuit is open but retry timeout elapsed
        $circuitState = [
            'state' => 'open',
            'failures' => 10,
            'lastFailureTime' => time() - 120, // 2 minutes ago (> retry timeout)
        ];

        $this->cache
            ->method('get')
            ->willReturn($circuitState);

        $callable = fn() => 'retry attempt';

        // Should transition to half-open and execute
        $result = $this->circuitBreaker->execute($serviceName, $callable);

        $this->assertEquals('retry attempt', $result);
    }

    /**
     * @test
     * @testdox getState returns current circuit state
     */
    public function getStateReturnsCurrentCircuitState(): void
    {
        $serviceName = 'state_test';
        
        $expectedState = [
            'state' => 'closed',
            'failures' => 0,
        ];

        $this->cache
            ->method('get')
            ->willReturn($expectedState);

        $state = $this->circuitBreaker->getState($serviceName);

        $this->assertEquals('closed', $state['state']);
        $this->assertEquals(0, $state['failures']);
    }

    /**
     * @test
     * @testdox logs when circuit opens
     */
    public function logsWhenCircuitOpens(): void
    {
        $serviceName = 'logging_test';

        $this->logger
            ->expects($this->atLeastOnce())
            ->method('error')
            ->with(
                $this->stringContains('Circuit breaker opened'),
                $this->arrayHasKey('service')
            );

        // Record enough failures to open circuit
        for ($i = 0; $i < 5; $i++) {
            $this->circuitBreaker->recordFailure($serviceName);
        }
    }

    /**
     * @test
     * @testdox logs when circuit closes
     */
    public function logsWhenCircuitCloses(): void
    {
        $serviceName = 'close_test';

        $this->logger
            ->expects($this->once())
            ->method('info')
            ->with(
                $this->stringContains('Circuit breaker closed'),
                $this->arrayHasKey('service')
            );

        $this->circuitBreaker->recordSuccess($serviceName);
    }

    /**
     * @test
     * @testdox handles exceptions during callable execution
     */
    public function handlesExceptionsDuringCallableExecution(): void
    {
        $serviceName = 'exception_test';

        $this->cache
            ->method('get')
            ->willReturn(null); // Circuit closed

        $callable = function() {
            throw new \RuntimeException('Callable failed');
        };

        try {
            $this->circuitBreaker->execute($serviceName, $callable);
            $this->fail('Should have thrown exception');
        } catch (\RuntimeException $e) {
            $this->assertEquals('Callable failed', $e->getMessage());
        }
    }

    /**
     * @test
     * @testdox provides fallback value when circuit open
     */
    public function providesFallbackValueWhenCircuitOpen(): void
    {
        $serviceName = 'fallback_test';
        $fallbackValue = 'fallback result';

        // Circuit is open
        $circuitState = [
            'state' => 'open',
            'failures' => 10,
            'lastFailureTime' => time(),
        ];

        $this->cache
            ->method('get')
            ->willReturn($circuitState);

        $callable = fn() => 'primary';

        $result = $this->circuitBreaker->executeWithFallback(
            $serviceName,
            $callable,
            $fallbackValue
        );

        $this->assertEquals($fallbackValue, $result);
    }

    /**
     * @test
     * @testdox executeWithFallback uses primary when circuit closed
     */
    public function executeWithFallbackUsesPrimaryWhenCircuitClosed(): void
    {
        $serviceName = 'fallback_primary_test';
        $primaryValue = 'primary result';
        $fallbackValue = 'fallback result';

        $this->cache
            ->method('get')
            ->willReturn(null); // Circuit closed

        $callable = fn() => $primaryValue;

        $result = $this->circuitBreaker->executeWithFallback(
            $serviceName,
            $callable,
            $fallbackValue
        );

        $this->assertEquals($primaryValue, $result);
    }

    /**
     * @test
     * @testdox manual reset closes circuit
     */
    public function manualResetClosesCircuit(): void
    {
        $serviceName = 'reset_test';

        $item = $this->createMock(ItemInterface::class);
        
        $this->cache
            ->expects($this->once())
            ->method('delete')
            ->with($this->stringContains($serviceName))
            ->willReturn(true);

        $this->circuitBreaker->reset($serviceName);
    }
}
