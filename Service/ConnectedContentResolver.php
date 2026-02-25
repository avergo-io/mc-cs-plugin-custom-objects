<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

class ConnectedContentResolver
{
    private SecureHttpClient $httpClient;
    private ContentCache $contentCache;

    public function __construct(SecureHttpClient $httpClient, ContentCache $contentCache)
    {
        $this->httpClient   = $httpClient;
        $this->contentCache = $contentCache;
    }

    /**
     * Resolve URL template by replacing {{field}} placeholders with contact data.
     */
    public function resolveUrl(string $urlTemplate, array $contactData): string
    {
        return preg_replace_callback('/\{\{([a-zA-Z0-9_]+)\}\}/', function ($matches) use ($contactData) {
            $field = $matches[1];

            return urlencode((string) ($contactData[$field] ?? ''));
        }, $urlTemplate) ?? $urlTemplate;
    }

    /**
     * Fetch content from resolved URL with per-contact caching.
     *
     * @return array{content: string, data: array|null} Raw content and parsed JSON data
     */
    public function fetchAndRender(string $resolvedUrl, int $cacheTtl, int $timeout = 5): array
    {
        $cacheKey = ContentCache::buildKey('connected', $resolvedUrl);

        $cached = $this->contentCache->get($cacheKey, $cacheTtl);
        if (null !== $cached) {
            $decoded = json_decode($cached, true);

            return [
                'content' => $cached,
                'data'    => JSON_ERROR_NONE === json_last_error() ? $decoded : null,
            ];
        }

        try {
            $raw = $this->httpClient->fetch($resolvedUrl, $timeout);
        } catch (\RuntimeException $e) {
            return ['content' => '', 'data' => null];
        }

        if ('' === $raw) {
            return ['content' => '', 'data' => null];
        }

        $this->contentCache->set($cacheKey, $raw);

        $decoded = json_decode($raw, true);

        return [
            'content' => $raw,
            'data'    => JSON_ERROR_NONE === json_last_error() ? $decoded : null,
        ];
    }

    /**
     * Replace {{varName.field}} references in content with fetched JSON data.
     */
    public function resolveVariableReferences(string $content, string $varName, ?array $data): string
    {
        if (null === $data) {
            return $content;
        }

        return preg_replace_callback(
            '/\{\{'.$varName.'\.([a-zA-Z0-9_.]+)\}\}/',
            function ($matches) use ($data) {
                return $this->resolveNestedValue($data, $matches[1]);
            },
            $content
        ) ?? $content;
    }

    private function resolveNestedValue(array $data, string $path): string
    {
        $keys = explode('.', $path);
        $current = $data;

        foreach ($keys as $key) {
            if (!is_array($current) || !array_key_exists($key, $current)) {
                return '';
            }
            $current = $current[$key];
        }

        if (is_array($current)) {
            return json_encode($current) ?: '';
        }

        return htmlspecialchars((string) $current, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
