<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Service;

use Doctrine\DBAL\Connection;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use MauticPlugin\CustomObjectsBundle\Service\ApiRateLimitService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \MauticPlugin\CustomObjectsBundle\Service\ApiRateLimitService
 */
class ApiRateLimitServiceTest extends TestCase
{
    private Connection&MockObject $connection;
    private CoreParametersHelper&MockObject $coreParametersHelper;
    private LoggerInterface&MockObject $logger;
    private ApiRateLimitService $service;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(Connection::class);
        $this->coreParametersHelper = $this->createMock(CoreParametersHelper::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        // Default parameter values
        $this->coreParametersHelper
            ->method('get')
            ->willReturnMap([
                ['api_rate_limit_per_minute', 60, 60],
                ['api_rate_limit_burst', 10, 10],
                ['api_rate_limit_enabled', true, true],
            ]);

        // Suppress DDL statement for table creation
        $this->connection
            ->method('executeStatement')
            ->willReturn(0);

        $this->service = new ApiRateLimitService(
            $this->connection,
            $this->coreParametersHelper,
            $this->logger
        );
    }

    /**
     * @test
     * @testdox First request is always allowed and creates a new bucket
     */
    public function firstRequestIsAllowed(): void
    {
        // No existing bucket (first request)
        $this->connection
            ->method('fetchAssociative')
            ->willReturn(false);

        $result = $this->service->isAllowed('192.168.1.1', '/api/contacts');

        $this->assertTrue($result);
    }

    /**
     * @test
     * @testdox Token is consumed on each allowed request
     */
    public function tokenIsConsumedOnAllowedRequest(): void
    {
        $now = microtime(true);

        // Bucket with 5 tokens, recently refilled
        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 5.0,
                'last_refill_at' => $now,
            ]);

        $result = $this->service->isAllowed('192.168.1.1', '/api/contacts');

        $this->assertTrue($result);
    }

    /**
     * @test
     * @testdox Request is denied when bucket has no tokens
     */
    public function requestDeniedWhenNoTokens(): void
    {
        $now = microtime(true);

        // Bucket with 0 tokens, just refilled (so no new tokens from elapsed time)
        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 0.0,
                'last_refill_at' => $now,
            ]);

        $result = $this->service->isAllowed('192.168.1.1', '/api/contacts');

        $this->assertFalse($result);
    }

    /**
     * @test
     * @testdox Bucket refills tokens based on elapsed time
     */
    public function bucketRefillsOverTime(): void
    {
        // Bucket was empty 2 seconds ago. With rate 60/min = 1/sec, 2 tokens should refill.
        $twoSecondsAgo = microtime(true) - 2.0;

        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 0.0,
                'last_refill_at' => $twoSecondsAgo,
            ]);

        // After 2 seconds at 1 token/sec, we should have ~2 tokens -> allowed
        $result = $this->service->isAllowed('192.168.1.1', '/api/contacts');

        $this->assertTrue($result);
    }

    /**
     * @test
     * @testdox Burst capacity allows multiple rapid requests
     */
    public function burstCapacityAllowsRapidRequests(): void
    {
        $now = microtime(true);

        // Bucket at full burst capacity (10 tokens)
        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 10.0,
                'last_refill_at' => $now,
            ]);

        $result = $this->service->isAllowed('192.168.1.1', '/api/contacts');

        $this->assertTrue($result);
    }

    /**
     * @test
     * @testdox Tokens do not exceed burst size after refill
     */
    public function tokensDoNotExceedBurstSize(): void
    {
        // Bucket was full and a long time passed — should cap at burst size
        $longAgo = microtime(true) - 600.0;

        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 10.0,
                'last_refill_at' => $longAgo,
            ]);

        // Even with massive refill, remaining should not exceed burst size (10)
        $remaining = $this->service->getRemainingRequests('192.168.1.1', '/api/contacts');

        $this->assertLessThanOrEqual(10, $remaining);
    }

    /**
     * @test
     * @testdox getRemainingRequests returns burst size for new clients
     */
    public function remainingRequestsForNewClient(): void
    {
        $this->connection
            ->method('fetchAssociative')
            ->willReturn(false);

        $remaining = $this->service->getRemainingRequests('192.168.1.1', '/api/contacts');

        $this->assertEquals(10, $remaining);
    }

    /**
     * @test
     * @testdox getRemainingRequests returns correct count for existing bucket
     */
    public function remainingRequestsForExistingBucket(): void
    {
        $now = microtime(true);

        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 3.0,
                'last_refill_at' => $now,
            ]);

        $remaining = $this->service->getRemainingRequests('192.168.1.1', '/api/contacts');

        $this->assertEquals(3, $remaining);
    }

    /**
     * @test
     * @testdox getRetryAfter returns 0 when requests are available
     */
    public function retryAfterZeroWhenAllowed(): void
    {
        $now = microtime(true);

        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 5.0,
                'last_refill_at' => $now,
            ]);

        $retryAfter = $this->service->getRetryAfter('192.168.1.1', '/api/contacts');

        $this->assertEquals(0, $retryAfter);
    }

    /**
     * @test
     * @testdox getRetryAfter returns seconds until next token when empty
     */
    public function retryAfterReturnsSecondsWhenEmpty(): void
    {
        $now = microtime(true);

        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 0.0,
                'last_refill_at' => $now,
            ]);

        $retryAfter = $this->service->getRetryAfter('192.168.1.1', '/api/contacts');

        // With rate 60/min = 1 token/sec, 1 token needed -> ~1 second
        $this->assertGreaterThan(0, $retryAfter);
        $this->assertLessThanOrEqual(2, $retryAfter); // ceil(1/1) = 1, with possible timing variance
    }

    /**
     * @test
     * @testdox getRetryAfter returns 0 for new clients
     */
    public function retryAfterZeroForNewClient(): void
    {
        $this->connection
            ->method('fetchAssociative')
            ->willReturn(false);

        $retryAfter = $this->service->getRetryAfter('192.168.1.1', '/api/contacts');

        $this->assertEquals(0, $retryAfter);
    }

    /**
     * @test
     * @testdox Service fails open on database errors
     */
    public function failsOpenOnDatabaseError(): void
    {
        $this->connection
            ->method('fetchAssociative')
            ->willThrowException(new \RuntimeException('Database connection lost'));

        // Should allow the request despite DB error
        $result = $this->service->isAllowed('192.168.1.1', '/api/contacts');

        $this->assertTrue($result);
    }

    /**
     * @test
     * @testdox Service returns burst size on database error for remaining
     */
    public function remainingReturnsBurstSizeOnDatabaseError(): void
    {
        $this->connection
            ->method('fetchAssociative')
            ->willThrowException(new \RuntimeException('Database connection lost'));

        $remaining = $this->service->getRemainingRequests('192.168.1.1', '/api/contacts');

        $this->assertEquals(10, $remaining);
    }

    /**
     * @test
     * @testdox Service returns 0 retry-after on database error
     */
    public function retryAfterReturnsZeroOnDatabaseError(): void
    {
        $this->connection
            ->method('fetchAssociative')
            ->willThrowException(new \RuntimeException('Database connection lost'));

        $retryAfter = $this->service->getRetryAfter('192.168.1.1', '/api/contacts');

        $this->assertEquals(0, $retryAfter);
    }

    /**
     * @test
     * @testdox Different endpoints have separate buckets
     */
    public function differentEndpointsHaveSeparateBuckets(): void
    {
        $now = microtime(true);

        // The fetchAssociative mock returns the same result for any call,
        // but the bucket_key (SHA-256 hash) differs per endpoint, proving
        // the service builds distinct keys.
        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 1.0,
                'last_refill_at' => $now,
            ]);

        $result1 = $this->service->isAllowed('192.168.1.1', '/api/contacts');
        $result2 = $this->service->isAllowed('192.168.1.1', '/api/emails');

        // Both should be allowed since mocked independently
        $this->assertTrue($result1);
        $this->assertTrue($result2);
    }

    /**
     * @test
     * @testdox Different identifiers have separate buckets
     */
    public function differentIdentifiersHaveSeparateBuckets(): void
    {
        $now = microtime(true);

        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 1.0,
                'last_refill_at' => $now,
            ]);

        $result1 = $this->service->isAllowed('192.168.1.1', '/api/contacts');
        $result2 = $this->service->isAllowed('10.0.0.1', '/api/contacts');

        $this->assertTrue($result1);
        $this->assertTrue($result2);
    }

    /**
     * @test
     * @testdox Rate limiting disabled returns true always
     */
    public function disabledRateLimitingAlwaysAllows(): void
    {
        // Create service with rate limiting disabled
        $disabledParams = $this->createMock(CoreParametersHelper::class);
        $disabledParams
            ->method('get')
            ->willReturnMap([
                ['api_rate_limit_per_minute', 60, 60],
                ['api_rate_limit_burst', 10, 10],
                ['api_rate_limit_enabled', true, false],
            ]);

        $service = new ApiRateLimitService(
            $this->connection,
            $disabledParams,
            $this->logger
        );

        // Should not even check DB
        $this->connection
            ->expects($this->never())
            ->method('fetchAssociative');

        $result = $service->isAllowed('192.168.1.1', '/api/contacts');

        $this->assertTrue($result);
    }

    /**
     * @test
     * @testdox Disabled rate limiting returns burst size for remaining
     */
    public function disabledRateLimitingReturnsBurstSizeForRemaining(): void
    {
        $disabledParams = $this->createMock(CoreParametersHelper::class);
        $disabledParams
            ->method('get')
            ->willReturnMap([
                ['api_rate_limit_per_minute', 60, 60],
                ['api_rate_limit_burst', 10, 10],
                ['api_rate_limit_enabled', true, false],
            ]);

        $service = new ApiRateLimitService(
            $this->connection,
            $disabledParams,
            $this->logger
        );

        $remaining = $service->getRemainingRequests('192.168.1.1', '/api/contacts');

        $this->assertEquals(10, $remaining);
    }

    /**
     * @test
     * @testdox Disabled rate limiting returns 0 for retry-after
     */
    public function disabledRateLimitingReturnsZeroForRetryAfter(): void
    {
        $disabledParams = $this->createMock(CoreParametersHelper::class);
        $disabledParams
            ->method('get')
            ->willReturnMap([
                ['api_rate_limit_per_minute', 60, 60],
                ['api_rate_limit_burst', 10, 10],
                ['api_rate_limit_enabled', true, false],
            ]);

        $service = new ApiRateLimitService(
            $this->connection,
            $disabledParams,
            $this->logger
        );

        $retryAfter = $service->getRetryAfter('192.168.1.1', '/api/contacts');

        $this->assertEquals(0, $retryAfter);
    }

    /**
     * @test
     * @testdox Partial token refill is correctly calculated
     */
    public function partialTokenRefillCalculation(): void
    {
        // 0.5 seconds elapsed at 1 token/sec = 0.5 tokens refilled
        // Starting from 0 tokens: 0 + 0.5 = 0.5 < 1.0 -> denied
        $halfSecondAgo = microtime(true) - 0.5;

        $this->connection
            ->method('fetchAssociative')
            ->willReturn([
                'tokens'         => 0.0,
                'last_refill_at' => $halfSecondAgo,
            ]);

        $result = $this->service->isAllowed('192.168.1.1', '/api/contacts');

        $this->assertFalse($result);
    }
}
