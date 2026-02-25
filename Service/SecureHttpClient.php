<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class SecureHttpClient
{
    private const MAX_RESPONSE_SIZE = 1048576; // 1MB
    private const BLOCKED_IP_RANGES = [
        '10.',
        '172.16.', '172.17.', '172.18.', '172.19.',
        '172.20.', '172.21.', '172.22.', '172.23.',
        '172.24.', '172.25.', '172.26.', '172.27.',
        '172.28.', '172.29.', '172.30.', '172.31.',
        '192.168.',
        '127.',
        '0.',
        '169.254.',
    ];

    private HttpClientInterface $httpClient;
    private LoggerInterface $logger;

    public function __construct(HttpClientInterface $httpClient, LoggerInterface $logger)
    {
        $this->httpClient = $httpClient;
        $this->logger     = $logger;
    }

    /**
     * Fetch content from a URL with SSRF protection.
     *
     * @throws \RuntimeException if URL is invalid or blocked
     */
    public function fetch(string $url, int $timeout = 5, array $headers = []): string
    {
        $this->validateUrl($url);

        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout'     => $timeout,
                'max_duration' => $timeout + 2,
                'headers'     => $headers,
            ]);

            $statusCode = $response->getStatusCode();
            if ($statusCode >= 400) {
                $this->logger->warning('SecureHttpClient: HTTP {code} from {url}', [
                    'code' => $statusCode,
                    'url'  => $url,
                ]);

                return '';
            }

            $content = $response->getContent(false);

            if (strlen($content) > self::MAX_RESPONSE_SIZE) {
                $content = substr($content, 0, self::MAX_RESPONSE_SIZE);
            }

            return $content;
        } catch (\Throwable $e) {
            $this->logger->error('SecureHttpClient: Failed to fetch {url}: {error}', [
                'url'   => $url,
                'error' => $e->getMessage(),
            ]);

            return '';
        }
    }

    private function validateUrl(string $url): void
    {
        $parsed = parse_url($url);

        if (false === $parsed || !isset($parsed['scheme'], $parsed['host'])) {
            throw new \RuntimeException('Invalid URL: '.$url);
        }

        if (!in_array(strtolower($parsed['scheme']), ['http', 'https'], true)) {
            throw new \RuntimeException('Only HTTP/HTTPS URLs are allowed');
        }

        $host = $parsed['host'];

        // Resolve hostname to IP
        $ip = gethostbyname($host);

        // Check for IPv6 loopback
        if ('::1' === $host || '0:0:0:0:0:0:0:1' === $host) {
            throw new \RuntimeException('Private/internal URLs are blocked');
        }

        // Check against blocked IP ranges
        foreach (self::BLOCKED_IP_RANGES as $range) {
            if (str_starts_with($ip, $range)) {
                throw new \RuntimeException('Private/internal URLs are blocked');
            }
        }
    }
}
