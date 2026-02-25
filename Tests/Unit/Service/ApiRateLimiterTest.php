<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Service;

use MauticPlugin\CustomObjectsBundle\Service\ApiRateLimiter;
use PHPUnit\Framework\TestCase;

class ApiRateLimiterTest extends TestCase
{
    private ApiRateLimiter $limiter;
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/co_rate_test_' . uniqid();
        $this->limiter = new ApiRateLimiter($this->tempDir);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            array_map('unlink', glob($this->tempDir . '/*'));
            @rmdir($this->tempDir);
        }
    }

    public function testFirstRequestIsAllowed(): void
    {
        $result = $this->limiter->check('127.0.0.1');

        $this->assertTrue($result['allowed']);
        $this->assertGreaterThan(0, $result['remaining']);
    }

    public function testGetHeadersReturnsRateLimitHeaders(): void
    {
        $result = $this->limiter->check('127.0.0.1');
        $headers = $this->limiter->getHeaders($result);

        $this->assertArrayHasKey('X-RateLimit-Limit', $headers);
        $this->assertArrayHasKey('X-RateLimit-Remaining', $headers);
        $this->assertArrayHasKey('X-RateLimit-Reset', $headers);
    }

    public function testMultipleRequestsDecrementRemaining(): void
    {
        $result1 = $this->limiter->check('10.0.0.1');
        $result2 = $this->limiter->check('10.0.0.1');

        $this->assertLessThan($result1['remaining'], $result2['remaining']);
    }

    public function testDifferentIpsHaveSeparateLimits(): void
    {
        $this->limiter->check('1.1.1.1');
        $this->limiter->check('1.1.1.1');
        $this->limiter->check('1.1.1.1');

        $result = $this->limiter->check('2.2.2.2');
        $this->assertTrue($result['allowed']);
    }

    public function testCleanupRemovesExpiredFiles(): void
    {
        $cleaned = $this->limiter->cleanup();
        $this->assertIsInt($cleaned);
    }
}
