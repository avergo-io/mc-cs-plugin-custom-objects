<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Health check endpoint for monitoring and deployment verification.
 * Does NOT require authentication — returns only operational status, no sensitive data.
 */
class HealthCheckController extends AbstractController
{
    private Connection $connection;
    private string $cacheDir;

    public function __construct(Connection $connection, string $cacheDir)
    {
        $this->connection = $connection;
        $this->cacheDir = $cacheDir;
    }

    public function checkAction(): JsonResponse
    {
        $checks = [];
        $healthy = true;

        // Check 1: Database connectivity
        try {
            $this->connection->executeQuery('SELECT 1');
            $checks['database'] = ['status' => 'ok'];
        } catch (\Throwable $e) {
            $checks['database'] = ['status' => 'error', 'message' => 'Connection failed'];
            $healthy = false;
        }

        // Check 2: Custom Objects table exists
        try {
            $this->connection->executeQuery('SELECT COUNT(*) FROM custom_object LIMIT 1');
            $checks['custom_objects_table'] = ['status' => 'ok'];
        } catch (\Throwable $e) {
            $checks['custom_objects_table'] = ['status' => 'error', 'message' => 'Table not found'];
            $healthy = false;
        }

        // Check 3: Data feed table exists
        try {
            $this->connection->executeQuery('SELECT COUNT(*) FROM custom_data_feed LIMIT 1');
            $checks['data_feed_table'] = ['status' => 'ok'];
        } catch (\Throwable $e) {
            $checks['data_feed_table'] = ['status' => 'warning', 'message' => 'Table not found'];
            // Not critical — don't mark unhealthy
        }

        // Check 4: Cache directory writable
        $cacheDir = $this->cacheDir;
        if (is_writable($cacheDir)) {
            $checks['cache_directory'] = ['status' => 'ok'];
        } else {
            $checks['cache_directory'] = ['status' => 'error', 'message' => 'Not writable'];
            $healthy = false;
        }

        // Check 5: OPcache status
        if (function_exists('opcache_get_status')) {
            $opcache = opcache_get_status(false);
            if ($opcache && !empty($opcache['opcache_enabled'])) {
                $checks['opcache'] = [
                    'status' => 'ok',
                    'hit_rate' => round($opcache['opcache_statistics']['opcache_hit_rate'] ?? 0, 1) . '%',
                ];
            } else {
                $checks['opcache'] = ['status' => 'warning', 'message' => 'Disabled or unavailable'];
            }
        } else {
            $checks['opcache'] = ['status' => 'warning', 'message' => 'Extension not loaded'];
        }

        // Check 6: Plugin version
        $checks['plugin_version'] = ['status' => 'ok', 'version' => '0.0.28'];

        return new JsonResponse([
            'status' => $healthy ? 'healthy' : 'unhealthy',
            'timestamp' => (new \DateTimeImmutable())->format('c'),
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }
}
