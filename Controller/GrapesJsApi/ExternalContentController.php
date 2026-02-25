<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use MauticPlugin\CustomObjectsBundle\Controller\JsonController;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Service\ContentCache;
use MauticPlugin\CustomObjectsBundle\Service\HtmlSanitizer;
use MauticPlugin\CustomObjectsBundle\Service\SecureHttpClient;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

class ExternalContentController extends JsonController
{
    public function __construct(
        private RequestStack $requestStack,
        private CustomObjectPermissionProvider $permissionProvider,
        private SecureHttpClient $httpClient,
        private ContentCache $contentCache,
        private HtmlSanitizer $htmlSanitizer
    ) {
    }

    public function previewAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->renderJson(['error' => $e->getMessage()], 403);
        }

        $request  = $this->requestStack->getCurrentRequest();
        $url      = $request->query->get('url', '');
        $cacheTtl = (int) $request->query->get('cache', 3600);

        if (empty($url)) {
            return $this->renderJson(['error' => 'URL is required', 'html' => ''], 400);
        }

        $cacheKey = ContentCache::buildKey('external_preview', $url);
        $cached   = $this->contentCache->get($cacheKey, $cacheTtl);

        if (null !== $cached) {
            return $this->renderJson(['html' => $cached, 'cached' => true]);
        }

        try {
            $raw = $this->httpClient->fetch($url, 5);
        } catch (\RuntimeException $e) {
            return $this->renderJson(['error' => $e->getMessage(), 'html' => '']);
        }

        if ('' === $raw) {
            return $this->renderJson(['html' => '', 'error' => 'Empty response']);
        }

        $sanitized = $this->htmlSanitizer->sanitize($raw);
        $this->contentCache->set($cacheKey, $sanitized);

        return $this->renderJson(['html' => $sanitized, 'cached' => false]);
    }
}
