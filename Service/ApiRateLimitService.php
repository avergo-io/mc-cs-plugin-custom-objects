<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Doctrine\DBAL\Connection;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Psr\Log\LoggerInterface;

/**
 * Token bucket rate limiter for Mautic API endpoints.
 *
 * Uses a database-backed token bucket algorithm for distributed rate limiting.
 * Each identifier+endpoint pair has a bucket that refills at a steady rate
 * and allows short bursts up to the configured burst size.
 *
 * Table: rate_limit_buckets (created via direct SQL if not exists).
 *
 * @see https://en.wikipedia.org/wiki/Token_bucket
 */
class ApiRateLimitService
{
    private Connection $connection;
    private CoreParametersHelper $coreParametersHelper;
    private LoggerInterface $logger;

    /** @var int Requests allowed per minute */
    private int $ratePerMinute;

    /** @var int Maximum burst capacity (max tokens in bucket) */
    private int $burstSize;

    /** @var bool Whether rate limiting is enabled */
    private bool $enabled;

    /** @var float Tokens added per second (ratePerMinute / 60) */
    private float $refillRate;

    private bool $tableVerified = false;

    public function __construct(
        Connection $connection,
        CoreParametersHelper $coreParametersHelper,
        LoggerInterface $logger
    ) {
        $this->connection = $connection;
        $this->coreParametersHelper = $coreParametersHelper;
        $this->logger = $logger;

        $this->ratePerMinute = (int) $this->coreParametersHelper->get('api_rate_limit_per_minute', 60);
        $this->burstSize = (int) $this->coreParametersHelper->get('api_rate_limit_burst', 10);
        $this->enabled = (bool) $this->coreParametersHelper->get('api_rate_limit_enabled', true);
        $this->refillRate = $this->ratePerMinute / 60.0;
    }

    /**
     * Check whether a request from $identifier to $endpoint is allowed.
     *
     * If allowed, one token is consumed from the bucket.
     * If denied, no tokens are consumed.
     *
     * @param string $identifier Unique client identifier (e.g. IP or IP+API key hash)
     * @param string $endpoint   Normalized API endpoint path
     */
    public function isAllowed(string $identifier, string $endpoint): bool
    {
        if (!$this->enabled) {
            return true;
        }

        $this->ensureTable();

        $bucketKey = $this->buildBucketKey($identifier, $endpoint);
        $now = microtime(true);

        try {
            $bucket = $this->fetchBucket($bucketKey);

            if (null === $bucket) {
                // First request — create bucket with (burstSize - 1) tokens (consuming 1)
                $this->createBucket($bucketKey, $identifier, $endpoint, $this->burstSize - 1, $now);

                return true;
            }

            // Calculate tokens to add since last refill
            $elapsed = $now - $bucket['last_refill_at'];
            $newTokens = $elapsed * $this->refillRate;
            $availableTokens = min($this->burstSize, $bucket['tokens'] + $newTokens);

            if ($availableTokens < 1.0) {
                // No tokens available — rate limited
                $this->logger->info('API rate limit exceeded', [
                    'identifier' => $identifier,
                    'endpoint'   => $endpoint,
                    'tokens'     => $availableTokens,
                ]);

                return false;
            }

            // Consume one token
            $this->updateBucket($bucketKey, $availableTokens - 1.0, $now);

            return true;
        } catch (\Throwable $e) {
            // On DB error, fail open (allow the request) to avoid blocking legitimate traffic
            $this->logger->error('API rate limit check failed, allowing request', [
                'error'      => $e->getMessage(),
                'identifier' => $identifier,
                'endpoint'   => $endpoint,
            ]);

            return true;
        }
    }

    /**
     * Get the number of remaining requests for the given identifier and endpoint.
     *
     * Does NOT consume a token.
     *
     * @param string $identifier Unique client identifier
     * @param string $endpoint   Normalized API endpoint path
     *
     * @return int Number of requests remaining (floored to integer)
     */
    public function getRemainingRequests(string $identifier, string $endpoint): int
    {
        if (!$this->enabled) {
            return $this->burstSize;
        }

        $this->ensureTable();

        $bucketKey = $this->buildBucketKey($identifier, $endpoint);
        $now = microtime(true);

        try {
            $bucket = $this->fetchBucket($bucketKey);

            if (null === $bucket) {
                return $this->burstSize;
            }

            $elapsed = $now - $bucket['last_refill_at'];
            $newTokens = $elapsed * $this->refillRate;
            $availableTokens = min($this->burstSize, $bucket['tokens'] + $newTokens);

            return max(0, (int) floor($availableTokens));
        } catch (\Throwable $e) {
            $this->logger->error('API rate limit remaining check failed', [
                'error' => $e->getMessage(),
            ]);

            return $this->burstSize;
        }
    }

    /**
     * Get the number of seconds until the next request will be allowed.
     *
     * Returns 0 if requests are currently allowed.
     *
     * @param string $identifier Unique client identifier
     * @param string $endpoint   Normalized API endpoint path
     *
     * @return int Seconds to wait (ceiling to integer), 0 if allowed now
     */
    public function getRetryAfter(string $identifier, string $endpoint): int
    {
        if (!$this->enabled) {
            return 0;
        }

        $this->ensureTable();

        $bucketKey = $this->buildBucketKey($identifier, $endpoint);
        $now = microtime(true);

        try {
            $bucket = $this->fetchBucket($bucketKey);

            if (null === $bucket) {
                return 0;
            }

            $elapsed = $now - $bucket['last_refill_at'];
            $newTokens = $elapsed * $this->refillRate;
            $availableTokens = min($this->burstSize, $bucket['tokens'] + $newTokens);

            if ($availableTokens >= 1.0) {
                return 0;
            }

            // Calculate seconds until 1 token is available
            $tokensNeeded = 1.0 - $availableTokens;
            $secondsToWait = $tokensNeeded / $this->refillRate;

            return (int) ceil($secondsToWait);
        } catch (\Throwable $e) {
            $this->logger->error('API rate limit retry-after check failed', [
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    /**
     * Build a deterministic bucket key from identifier and endpoint.
     */
    private function buildBucketKey(string $identifier, string $endpoint): string
    {
        return hash('sha256', $identifier . '::' . $endpoint);
    }

    /**
     * Fetch a bucket row from the database.
     *
     * @return array{tokens: float, last_refill_at: float}|null
     */
    private function fetchBucket(string $bucketKey): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT tokens, last_refill_at FROM rate_limit_buckets WHERE bucket_key = ?',
            [$bucketKey]
        );

        if (false === $row || null === $row) {
            return null;
        }

        return [
            'tokens'         => (float) $row['tokens'],
            'last_refill_at' => (float) $row['last_refill_at'],
        ];
    }

    /**
     * Create a new bucket row.
     */
    private function createBucket(
        string $bucketKey,
        string $identifier,
        string $endpoint,
        float $tokens,
        float $now
    ): void {
        $this->connection->executeStatement(
            'INSERT INTO rate_limit_buckets (bucket_key, identifier, endpoint, tokens, last_refill_at, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE tokens = VALUES(tokens), last_refill_at = VALUES(last_refill_at)',
            [$bucketKey, $identifier, $endpoint, $tokens, $now]
        );
    }

    /**
     * Update an existing bucket's token count and refill timestamp.
     */
    private function updateBucket(string $bucketKey, float $tokens, float $now): void
    {
        $this->connection->executeStatement(
            'UPDATE rate_limit_buckets SET tokens = ?, last_refill_at = ? WHERE bucket_key = ?',
            [$tokens, $now, $bucketKey]
        );
    }

    /**
     * Ensure the rate_limit_buckets table exists.
     *
     * Uses CREATE TABLE IF NOT EXISTS to be idempotent.
     * Called once per request cycle (cached in $tableVerified).
     */
    private function ensureTable(): void
    {
        if ($this->tableVerified) {
            return;
        }

        try {
            $this->connection->executeStatement('
                CREATE TABLE IF NOT EXISTS rate_limit_buckets (
                    bucket_key   VARCHAR(64)    NOT NULL,
                    identifier   VARCHAR(255)   NOT NULL,
                    endpoint     VARCHAR(255)   NOT NULL,
                    tokens       DOUBLE         NOT NULL DEFAULT 0,
                    last_refill_at DOUBLE       NOT NULL DEFAULT 0,
                    created_at   DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (bucket_key),
                    INDEX idx_rate_limit_identifier (identifier),
                    INDEX idx_rate_limit_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ');

            $this->tableVerified = true;
        } catch (\Throwable $e) {
            $this->logger->error('Failed to ensure rate_limit_buckets table', [
                'error' => $e->getMessage(),
            ]);
            // Set verified to avoid repeated DDL attempts
            $this->tableVerified = true;
        }
    }

    /**
     * Purge expired bucket entries older than the given age in seconds.
     *
     * Buckets that haven't been touched in a long time can be safely removed
     * since they would have fully refilled anyway.
     *
     * @param int $maxAgeSeconds Maximum age in seconds (default: 3600 = 1 hour)
     *
     * @return int Number of rows deleted
     */
    public function purgeExpiredBuckets(int $maxAgeSeconds = 3600): int
    {
        $this->ensureTable();

        $threshold = microtime(true) - $maxAgeSeconds;

        try {
            return (int) $this->connection->executeStatement(
                'DELETE FROM rate_limit_buckets WHERE last_refill_at < ?',
                [$threshold]
            );
        } catch (\Throwable $e) {
            $this->logger->error('Failed to purge expired rate limit buckets', [
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }
}
