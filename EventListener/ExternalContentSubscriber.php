<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Event\EmailSendEvent;
use MauticPlugin\CustomObjectsBundle\Service\ContentCache;
use MauticPlugin\CustomObjectsBundle\Service\HtmlSanitizer;
use MauticPlugin\CustomObjectsBundle\Service\SecureHttpClient;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class ExternalContentSubscriber implements EventSubscriberInterface
{
    private const TOKEN_REGEX = '/\{external-content\s+url="([^"]+)"(?:\s+cache=(\d+))?\}/';

    private SecureHttpClient $httpClient;
    private ContentCache $contentCache;
    private HtmlSanitizer $htmlSanitizer;
    private int $maxTokensPerEmail;
    private int $defaultCacheTtl;

    public function __construct(
        SecureHttpClient $httpClient,
        ContentCache $contentCache,
        HtmlSanitizer $htmlSanitizer,
        int $maxTokensPerEmail = 5,
        int $defaultCacheTtl = 3600
    ) {
        $this->httpClient        = $httpClient;
        $this->contentCache      = $contentCache;
        $this->htmlSanitizer     = $htmlSanitizer;
        $this->maxTokensPerEmail = $maxTokensPerEmail;
        $this->defaultCacheTtl   = $defaultCacheTtl;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_SEND    => ['onEmailSend', -5],
            EmailEvents::EMAIL_ON_DISPLAY => ['onEmailSend', -5],
        ];
    }

    public function onEmailSend(EmailSendEvent $event): void
    {
        $content = $event->getContent();

        if (!str_contains($content, '{external-content')) {
            return;
        }

        $count = 0;
        $maxTokens = $this->maxTokensPerEmail;
        $defaultTtl = $this->defaultCacheTtl;
        $content = preg_replace_callback(self::TOKEN_REGEX, function ($matches) use (&$count, $maxTokens, $defaultTtl) {
            ++$count;
            if ($count > $maxTokens) {
                return '';
            }

            $url      = $matches[1];
            $cacheTtl = isset($matches[2]) ? (int) $matches[2] : $defaultTtl;

            return $this->fetchContent($url, $cacheTtl);
        }, $content) ?? $content;

        $event->setContent($content);
    }

    private function fetchContent(string $url, int $cacheTtl): string
    {
        $cacheKey = ContentCache::buildKey('external', $url);

        // Check cache first
        $cached = $this->contentCache->get($cacheKey, $cacheTtl);
        if (null !== $cached) {
            return $cached;
        }

        try {
            $raw = $this->httpClient->fetch($url);
        } catch (\RuntimeException $e) {
            // SSRF block or invalid URL — return empty
            return '';
        }

        if ('' === $raw) {
            return '';
        }

        $sanitized = $this->htmlSanitizer->sanitize($raw);

        $this->contentCache->set($cacheKey, $sanitized);

        return $sanitized;
    }
}
