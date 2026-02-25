<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Psr\Log\LoggerInterface;

/**
 * Silent Failure Detector
 * 
 * Detects and logs failures that might otherwise go unnoticed.
 * Critical for maintaining system reliability and diagnosing issues.
 * 
 * Usage:
 *   $this->silentFailureDetector->logCacheMiss('custom_object_123');
 *   $this->silentFailureDetector->logEventNotFired('CustomObjectPostSaveEvent');
 */
class SilentFailureDetector
{
    public const FAILURE_CACHE_INVALIDATION = 'cache_invalidation_failed';
    public const FAILURE_EVENT_NOT_FIRED = 'event_not_fired';
    public const FAILURE_IMPORT_ROW_SKIPPED = 'import_row_skipped';
    public const FAILURE_QUERY_TIMEOUT = 'query_timeout';
    public const FAILURE_TOKEN_PARSE = 'token_parse_failed';
    public const FAILURE_PERMISSION_DENIED = 'permission_denied_silent';
    public const FAILURE_GRAPESJS_BLOCK = 'grapesjs_block_registration_failed';
    public const FAILURE_EXPORT_JOB = 'export_job_failed';
    public const FAILURE_WEBHOOK_DELIVERY = 'webhook_delivery_failed';
    public const FAILURE_ATTRIBUTION = 'attribution_tracking_failed';

    private LoggerInterface $logger;
    private array $failureCounters = [];

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    /**
     * Log cache invalidation failure
     * 
     * Indicates stale data may be served to users
     */
    public function logCacheInvalidationFailure(string $cacheKey, \Throwable $exception = null): void
    {
        $this->log(
            self::FAILURE_CACHE_INVALIDATION,
            'critical',
            'Cache invalidation failed',
            [
                'cache_key' => $cacheKey,
                'exception' => $exception ? $exception->getMessage() : null,
                'impact' => 'Users may see stale data',
            ]
        );
    }

    /**
     * Log event listener not firing
     * 
     * Critical for detecting broken event chains
     */
    public function logEventNotFired(string $eventName, string $expectedSubscriber): void
    {
        $this->log(
            self::FAILURE_EVENT_NOT_FIRED,
            'error',
            'Expected event subscriber did not fire',
            [
                'event_name' => $eventName,
                'expected_subscriber' => $expectedSubscriber,
                'impact' => 'Workflow may be incomplete',
            ]
        );
    }

    /**
     * Log import row skipped
     * 
     * Tracks data quality issues in imports
     */
    public function logImportRowSkipped(
        int $rowNumber,
        string $reason,
        array $rowData = [],
        string $fileName = null
    ): void {
        $this->log(
            self::FAILURE_IMPORT_ROW_SKIPPED,
            'warning',
            'Import row skipped due to validation error',
            [
                'file_name' => $fileName,
                'row_number' => $rowNumber,
                'reason' => $reason,
                'row_data' => $this->sanitizeRowData($rowData),
                'impact' => 'Incomplete data import',
            ]
        );
    }

    /**
     * Log query timeout
     * 
     * Indicates performance issues or complex queries
     */
    public function logQueryTimeout(string $queryType, float $executionTime, array $filters = []): void
    {
        $this->log(
            self::FAILURE_QUERY_TIMEOUT,
            'error',
            'Query exceeded execution time limit',
            [
                'query_type' => $queryType,
                'execution_time_ms' => $executionTime,
                'filters' => $filters,
                'impact' => 'Incomplete or missing results',
            ]
        );
    }

    /**
     * Log token parsing failure
     * 
     * Critical for email personalization
     */
    public function logTokenParseFailure(string $tokenString, string $error, string $context = null): void
    {
        $this->log(
            self::FAILURE_TOKEN_PARSE,
            'error',
            'Token parsing failed silently',
            [
                'token_string' => $tokenString,
                'parse_error' => $error,
                'context' => $context,
                'impact' => 'Empty or incorrect content in emails',
            ]
        );
    }

    /**
     * Log silent permission denial
     * 
     * Tracks when features are hidden due to permissions
     */
    public function logPermissionDenied(
        string $userId,
        string $resource,
        string $action,
        bool $wasVisible = false
    ): void {
        $this->log(
            self::FAILURE_PERMISSION_DENIED,
            'warning',
            'Permission check denied access',
            [
                'user_id' => $userId,
                'resource' => $resource,
                'action' => $action,
                'was_visible_in_ui' => $wasVisible,
                'impact' => $wasVisible ? 'Feature appears disabled to user' : 'Feature hidden',
            ]
        );
    }

    /**
     * Log GrapesJS block registration failure
     * 
     * Blocks won't appear in email builder
     */
    public function logGrapesJsBlockFailure(string $blockName, string $error): void
    {
        $this->log(
            self::FAILURE_GRAPESJS_BLOCK,
            'error',
            'GrapesJS block failed to register',
            [
                'block_name' => $blockName,
                'error' => $error,
                'impact' => 'Block missing from email builder',
            ]
        );
    }

    /**
     * Log export job failure
     * 
     * User may be waiting for file that never arrives
     */
    public function logExportJobFailure(
        string $jobId,
        string $objectAlias,
        int $expectedRows,
        \Throwable $exception = null
    ): void {
        $this->log(
            self::FAILURE_EXPORT_JOB,
            'error',
            'Export job failed without user notification',
            [
                'job_id' => $jobId,
                'object_alias' => $objectAlias,
                'expected_rows' => $expectedRows,
                'exception' => $exception ? $exception->getMessage() : null,
                'impact' => 'No file generated, user may be waiting',
            ]
        );
    }

    /**
     * Log webhook delivery failure
     * 
     * External systems not receiving notifications
     */
    public function logWebhookDeliveryFailure(
        string $webhookUrl,
        string $eventType,
        int $httpStatus = null,
        string $error = null
    ): void {
        $this->log(
            self::FAILURE_WEBHOOK_DELIVERY,
            'error',
            'Webhook delivery failed',
            [
                'webhook_url' => $this->sanitizeUrl($webhookUrl),
                'event_type' => $eventType,
                'http_status' => $httpStatus,
                'error' => $error,
                'impact' => 'External system not notified',
            ]
        );
    }

    /**
     * Log attribution tracking failure
     * 
     * Revenue data will be incomplete
     */
    public function logAttributionFailure(
        string $contactId,
        string $eventType,
        string $reason
    ): void {
        $this->log(
            self::FAILURE_ATTRIBUTION,
            'error',
            'Attribution tracking failed',
            [
                'contact_id' => $contactId,
                'event_type' => $eventType,
                'reason' => $reason,
                'impact' => 'Missing revenue attribution data',
            ]
        );
    }

    /**
     * Get failure counts for monitoring
     * 
     * Useful for dashboards and alerting
     */
    public function getFailureCount(string $failureType): int
    {
        return $this->failureCounters[$failureType] ?? 0;
    }

    /**
     * Get all failure counts
     */
    public function getAllFailureCounts(): array
    {
        return $this->failureCounters;
    }

    /**
     * Reset failure counters
     */
    public function resetCounters(): void
    {
        $this->failureCounters = [];
    }

    /**
     * Internal logging method with counter tracking
     */
    private function log(string $failureType, string $level, string $message, array $context): void
    {
        // Increment counter
        if (!isset($this->failureCounters[$failureType])) {
            $this->failureCounters[$failureType] = 0;
        }
        $this->failureCounters[$failureType]++;

        // Add standard context
        $context['failure_type'] = $failureType;
        $context['failure_count'] = $this->failureCounters[$failureType];
        $context['timestamp'] = new \DateTime();

        // Log based on level
        match ($level) {
            'critical' => $this->logger->critical($message, $context),
            'error' => $this->logger->error($message, $context),
            'warning' => $this->logger->warning($message, $context),
            default => $this->logger->info($message, $context),
        };
    }

    /**
     * Sanitize row data to prevent sensitive info in logs
     */
    private function sanitizeRowData(array $rowData): array
    {
        $sensitiveFields = ['password', 'ssn', 'credit_card', 'api_key', 'token'];
        
        foreach ($rowData as $key => $value) {
            foreach ($sensitiveFields as $sensitive) {
                if (stripos($key, $sensitive) !== false) {
                    $rowData[$key] = '[REDACTED]';
                }
            }
        }
        
        // Limit size to prevent huge logs
        return array_slice($rowData, 0, 10);
    }

    /**
     * Sanitize URL to hide credentials
     */
    private function sanitizeUrl(string $url): string
    {
        $parsed = parse_url($url);
        
        if (isset($parsed['user']) || isset($parsed['pass'])) {
            return sprintf(
                '%s://[REDACTED]@%s%s',
                $parsed['scheme'] ?? 'http',
                $parsed['host'] ?? 'unknown',
                $parsed['path'] ?? ''
            );
        }
        
        return $url;
    }
}
