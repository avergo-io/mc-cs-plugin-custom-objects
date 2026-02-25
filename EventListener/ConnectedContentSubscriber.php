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
use MauticPlugin\CustomObjectsBundle\Service\ConnectedContentResolver;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class ConnectedContentSubscriber implements EventSubscriberInterface
{
    private const TOKEN_REGEX = '/\{connected-content\s+url="([^"]+)"(?:\s+cache=(\d+))?(?:\s+as=([a-zA-Z0-9_]+))?\}/';

    private ConnectedContentResolver $resolver;
    private int $maxTokens;
    private int $maxTotalTimeout;
    private int $defaultCacheTtl;

    public function __construct(
        ConnectedContentResolver $resolver,
        int $maxTokens = 3,
        int $maxTotalTimeout = 5,
        int $defaultCacheTtl = 300
    ) {
        $this->resolver        = $resolver;
        $this->maxTokens       = $maxTokens;
        $this->maxTotalTimeout = $maxTotalTimeout;
        $this->defaultCacheTtl = $defaultCacheTtl;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_SEND    => ['onEmailSend', -20],
            EmailEvents::EMAIL_ON_DISPLAY => ['onEmailSend', -20],
        ];
    }

    public function onEmailSend(EmailSendEvent $event): void
    {
        $content = $event->getContent();

        if (!str_contains($content, '{connected-content')) {
            return;
        }

        $contactData = $event->getLead() ?? [];
        $tokenCount  = 0;
        $variables   = []; // Stores fetched data by variable name
        $maxTokens   = $this->maxTokens;
        $maxTimeout  = $this->maxTotalTimeout;
        $defaultTtl  = $this->defaultCacheTtl;

        // First pass: fetch all connected-content tokens and collect data
        $content = preg_replace_callback(self::TOKEN_REGEX, function ($matches) use ($contactData, &$tokenCount, &$variables, $maxTokens, $maxTimeout, $defaultTtl) {
            ++$tokenCount;
            if ($tokenCount > $maxTokens) {
                return ''; // Rate limit exceeded
            }

            $urlTemplate = $matches[1];
            $cacheTtl    = isset($matches[2]) ? (int) $matches[2] : $defaultTtl;
            $varName     = $matches[3] ?? null;

            // Resolve URL with contact data
            $resolvedUrl = $this->resolver->resolveUrl($urlTemplate, $contactData);

            // Fetch with per-contact cache
            $perTokenTimeout = (int) ceil($maxTimeout / max(1, $maxTokens));
            $result = $this->resolver->fetchAndRender($resolvedUrl, $cacheTtl, $perTokenTimeout);

            // Store data for variable references if 'as=varName' specified
            if (null !== $varName && null !== $result['data']) {
                $variables[$varName] = $result['data'];
            }

            // If 'as=varName' is used, the token itself renders empty (data used via {{varName.field}})
            if (null !== $varName) {
                return '';
            }

            // Otherwise, insert the raw content (sanitized)
            return htmlspecialchars($result['content'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }, $content) ?? $content;

        // Second pass: resolve {{varName.field}} references
        foreach ($variables as $varName => $data) {
            $content = $this->resolver->resolveVariableReferences($content, $varName, $data);
        }

        $event->setContent($content);
    }
}
