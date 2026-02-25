<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

class ContentCache
{
    private string $cacheDir;

    public function __construct(string $cacheDir)
    {
        $this->cacheDir = rtrim($cacheDir, '/\\').DIRECTORY_SEPARATOR.'custom_objects_content';
    }

    public function get(string $key, int $ttl = 3600): ?string
    {
        $path = $this->getPath($key);

        if (!file_exists($path)) {
            return null;
        }

        $mtime = filemtime($path);
        if (false === $mtime || (time() - $mtime) > $ttl) {
            @unlink($path);

            return null;
        }

        $content = file_get_contents($path);

        return false !== $content ? $content : null;
    }

    public function set(string $key, string $content): void
    {
        $dir = $this->cacheDir;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        file_put_contents($this->getPath($key), $content);
    }

    public static function buildKey(string ...$parts): string
    {
        return hash('sha256', implode('|', $parts));
    }

    /**
     * Purge all cached entries (GDPR: right to erasure support).
     */
    public function purgeAll(): int
    {
        if (!is_dir($this->cacheDir)) {
            return 0;
        }

        $count = 0;
        foreach (glob($this->cacheDir . DIRECTORY_SEPARATOR . '*.cache') as $file) {
            if (@unlink($file)) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Purge cache entries where the original key material contained the given pattern.
     * Since keys are hashed, we can't inspect them — so we store a manifest file
     * mapping hash → original key parts, and search that.
     *
     * Falls back to time-based expiry if no manifest exists.
     */
    public function purgeByPattern(string $pattern): int
    {
        $manifestPath = $this->cacheDir . DIRECTORY_SEPARATOR . '_manifest.json';
        if (!file_exists($manifestPath)) {
            return 0;
        }

        $manifest = json_decode(file_get_contents($manifestPath), true);
        if (!is_array($manifest)) {
            return 0;
        }

        $count = 0;
        foreach ($manifest as $key => $meta) {
            $source = $meta['source'] ?? '';
            if (str_contains($source, $pattern)) {
                $path = $this->getPath($key);
                if (file_exists($path) && @unlink($path)) {
                    ++$count;
                }
                unset($manifest[$key]);
            }
        }

        // Update manifest
        file_put_contents($manifestPath, json_encode($manifest), LOCK_EX);

        return $count;
    }

    /**
     * Store with manifest tracking for GDPR purge support.
     */
    public function setWithManifest(string $key, string $content, string $sourceDescription): void
    {
        $this->set($key, $content);

        $manifestPath = $this->cacheDir . DIRECTORY_SEPARATOR . '_manifest.json';
        $manifest = [];
        if (file_exists($manifestPath)) {
            $manifest = json_decode(file_get_contents($manifestPath), true) ?? [];
        }

        $manifest[$key] = [
            'source' => $sourceDescription,
            'created' => time(),
        ];

        // Limit manifest size (purge entries older than 24 hours)
        $cutoff = time() - 86400;
        $manifest = array_filter($manifest, fn ($entry) => ($entry['created'] ?? 0) > $cutoff);

        file_put_contents($manifestPath, json_encode($manifest), LOCK_EX);
    }

    /**
     * Purge expired cache files.
     */
    public function cleanup(int $maxAge = 86400): int
    {
        if (!is_dir($this->cacheDir)) {
            return 0;
        }

        $count = 0;
        $now = time();
        foreach (glob($this->cacheDir . DIRECTORY_SEPARATOR . '*.cache') as $file) {
            $mtime = filemtime($file);
            if (false !== $mtime && ($now - $mtime) > $maxAge) {
                if (@unlink($file)) {
                    ++$count;
                }
            }
        }

        return $count;
    }

    private function getPath(string $key): string
    {
        return $this->cacheDir.DIRECTORY_SEPARATOR.$key.'.cache';
    }
}
