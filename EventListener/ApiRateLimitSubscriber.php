<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use MauticPlugin\CustomObjectsBundle\Service\ApiRateLimiter;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Applies rate limiting to all GrapesJS API endpoints.
 * Returns 429 Too Many Requests when limit exceeded.
 */
class ApiRateLimitSubscriber implements EventSubscriberInterface
{
    private ApiRateLimiter $rateLimiter;

    public function __construct(ApiRateLimiter $rateLimiter)
    {
        $this->rateLimiter = $rateLimiter;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 10],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();

        // Only rate limit GrapesJS API endpoints
        if (!str_contains($path, '/custom-objects/grapesjs-api/')) {
            return;
        }

        // Health check is exempt from rate limiting
        if (str_contains($path, '/health')) {
            return;
        }

        $endpoint = $this->normalizeEndpoint($path);
        $result = $this->rateLimiter->check($endpoint);

        if (!$result['allowed']) {
            $response = new JsonResponse([
                'error' => 'Rate limit exceeded',
                'retry_after' => $result['reset'] - time(),
            ], 429);

            foreach ($this->rateLimiter->getHeaders($result) as $name => $value) {
                $response->headers->set($name, $value);
            }
            $response->headers->set('Retry-After', (string) ($result['reset'] - time()));

            $event->setResponse($response);
        }
    }

    private function normalizeEndpoint(string $path): string
    {
        // Normalize path to a consistent key for rate limiting
        // e.g., /s/custom-objects/grapesjs-api/objects.json -> objects
        if (preg_match('#/grapesjs-api/(.+?)(?:\.json)?$#', $path, $m)) {
            return preg_replace('#/[0-9]+#', '/{id}', $m[1]);
        }

        return 'api';
    }
}
