<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * API-level rate limiting for GrapesJS API endpoints.
 *
 * Uses file-based storage (compatible with any Mautic install, no Redis required).
 * Tracks requests per IP per minute with configurable limits.
 */
class ApiRateLimiter
{
    private string $cacheDir;
    private RequestStack $requestStack;
    private int $maxRequestsPerMinute;
    private int $maxRequestsPerHour;

    public function __construct(
        string $cacheDir,
        RequestStack $requestStack,
        int $maxRequestsPerMinute = 60,
        int $maxRequestsPerHour = 600
    ) {
        $this->cacheDir = $cacheDir . '/rate_limits';
        $this->requestStack = $requestStack;
        $this->maxRequestsPerMinute = $maxRequestsPerMinute;
        $this->maxRequestsPerHour = $maxRequestsPerHour;
    }

    /**
     * Check if the current request should be rate limited.
     *
     * @return array{allowed: bool, remaining: int, reset: int, limit: int}
     */
    public function check(string $endpoint = 'default'): array
    {
        $ip = $this->getClientIp();
        $key = $this->buildKey($ip, $endpoint);

        $minuteWindow = $this->getWindow($key, 'minute', 60);
        $hourWindow = $this->getWindow($key, 'hour', 3600);

        // Check minute limit
        if ($minuteWindow['count'] >= $this->maxRequestsPerMinute) {
            return [
                'allowed' => false,
                'remaining' => 0,
                'reset' => $minuteWindow['reset'],
                'limit' => $this->maxRequestsPerMinute,
                'window' => 'minute',
            ];
        }

        // Check hour limit
        if ($hourWindow['count'] >= $this->maxRequestsPerHour) {
            return [
                'allowed' => false,
                'remaining' => 0,
                'reset' => $hourWindow['reset'],
                'limit' => $this->maxRequestsPerHour,
                'window' => 'hour',
            ];
        }

        // Increment counters
        $this->increment($key, 'minute', 60);
        $this->increment($key, 'hour', 3600);

        $remaining = $this->maxRequestsPerMinute - $minuteWindow['count'] - 1;

        return [
            'allowed' => true,
            'remaining' => max(0, $remaining),
            'reset' => $minuteWindow['reset'],
            'limit' => $this->maxRequestsPerMinute,
            'window' => 'minute',
        ];
    }

    /**
     * Get rate limit headers for the response.
     *
     * @return array<string, string>
     */
    public function getHeaders(array $result): array
    {
        return [
            'X-RateLimit-Limit' => (string) $result['limit'],
            'X-RateLimit-Remaining' => (string) $result['remaining'],
            'X-RateLimit-Reset' => (string) $result['reset'],
        ];
    }

    private function getClientIp(): string
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request) {
            return 'unknown';
        }

        return $request->getClientIp() ?? 'unknown';
    }

    private function buildKey(string $ip, string $endpoint): string
    {
        return hash('sha256', $ip . ':' . $endpoint);
    }

    private function getWindow(string $key, string $window, int $ttl): array
    {
        $file = $this->getFilePath($key, $window);
        if (!file_exists($file)) {
            return ['count' => 0, 'reset' => time() + $ttl];
        }

        $data = json_decode(file_get_contents($file), true);
        if (!$data || ($data['expires'] ?? 0) < time()) {
            @unlink($file);
            return ['count' => 0, 'reset' => time() + $ttl];
        }

        return [
            'count' => $data['count'] ?? 0,
            'reset' => $data['expires'] ?? time() + $ttl,
        ];
    }

    private function increment(string $key, string $window, int $ttl): void
    {
        $dir = $this->cacheDir;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $file = $this->getFilePath($key, $window);

        $data = ['count' => 1, 'expires' => time() + $ttl];
        if (file_exists($file)) {
            $existing = json_decode(file_get_contents($file), true);
            if ($existing && ($existing['expires'] ?? 0) >= time()) {
                $data['count'] = ($existing['count'] ?? 0) + 1;
                $data['expires'] = $existing['expires'];
            }
        }

        file_put_contents($file, json_encode($data), LOCK_EX);
    }

    private function getFilePath(string $key, string $window): string
    {
        return $this->cacheDir . '/' . $key . '_' . $window . '.json';
    }

    /**
     * Clean up expired rate limit files.
     */
    public function cleanup(): void
    {
        if (!is_dir($this->cacheDir)) {
            return;
        }

        $now = time();
        foreach (glob($this->cacheDir . '/*.json') as $file) {
            $data = @json_decode(file_get_contents($file), true);
            if (!$data || ($data['expires'] ?? 0) < $now) {
                @unlink($file);
            }
        }
    }
}
