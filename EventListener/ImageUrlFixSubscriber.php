<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Event\EmailSendEvent;
use MauticPlugin\CustomObjectsBundle\Provider\ConfigProvider;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Fixes relative image URLs in email content after token resolution.
 *
 * When Custom Object fields store relative image paths (e.g., /media/images/product.jpg),
 * the token resolver outputs them as-is. Email clients cannot resolve relative URLs,
 * causing broken images and spam filter triggers.
 *
 * This subscriber runs AFTER token resolution (priority -5) and converts any
 * relative <img src="..."> URLs to absolute URLs using the Mautic site URL.
 */
class ImageUrlFixSubscriber implements EventSubscriberInterface
{
    private ConfigProvider $configProvider;
    private CoreParametersHelper $coreParametersHelper;

    public function __construct(
        ConfigProvider $configProvider,
        CoreParametersHelper $coreParametersHelper
    ) {
        $this->configProvider = $configProvider;
        $this->coreParametersHelper = $coreParametersHelper;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_SEND    => ['fixRelativeImageUrls', -5],
            EmailEvents::EMAIL_ON_DISPLAY => ['fixRelativeImageUrls', -5],
        ];
    }

    public function fixRelativeImageUrls(EmailSendEvent $event): void
    {
        if (!$this->configProvider->pluginIsEnabled()) {
            return;
        }

        $content = $event->getContent();
        if (empty($content)) {
            return;
        }

        $siteUrl = rtrim((string) $this->coreParametersHelper->get('site_url', ''), '/');
        if (empty($siteUrl)) {
            return;
        }

        // Fix <img src="/..."> — relative paths starting with /
        // Fix <img src="media/..."> — relative paths without leading /
        // Don't touch already-absolute URLs (http://, https://, data:, //)
        $fixed = preg_replace_callback(
            '/<img\b([^>]*?)src\s*=\s*(["\'])([^"\']+)\2/i',
            function ($matches) use ($siteUrl) {
                $prefix = $matches[1];
                $quote = $matches[2];
                $url = $matches[3];

                // Skip already-absolute URLs, data URIs, protocol-relative, and placeholder services
                if (preg_match('#^(https?://|data:|//)#i', $url)) {
                    return $matches[0];
                }

                // Skip token syntax that hasn't been resolved yet
                if (str_contains($url, '{custom-object=') || str_contains($url, '{contactfield=')) {
                    return $matches[0];
                }

                // Ensure leading slash for relative paths
                if ('/' !== $url[0]) {
                    $url = '/' . $url;
                }

                return '<img' . $prefix . 'src=' . $quote . $siteUrl . $url . $quote;
            },
            $content
        );

        if ($fixed !== $content) {
            $event->setContent($fixed);
        }

        // Also fix plain-text version if it contains image URLs (unlikely but safe)
        $plainText = $event->getPlainText();
        if (!empty($plainText)) {
            $fixedPlain = preg_replace_callback(
                '#(?<!["\'])(/media/[^\s"\'<>]+)#',
                function ($matches) use ($siteUrl) {
                    return $siteUrl . $matches[1];
                },
                $plainText
            );
            if ($fixedPlain !== $plainText) {
                $event->setPlainText($fixedPlain);
            }
        }
    }
}
