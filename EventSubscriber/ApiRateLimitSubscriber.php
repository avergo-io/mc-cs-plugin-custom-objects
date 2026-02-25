<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventSubscriber;

use MauticPlugin\CustomObjectsBundle\Service\ApiRateLimitService;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Global API rate limiting subscriber using token bucket algorithm.
 *
 * Applies to all /api/ routes. Identifies clients by IP address + API key
 * (if present). Returns 429 Too Many Requests with standard rate limit
 * headers when the limit is exceeded. Admin users bypass rate limiting.
 *
 * Runs at priority 256 (very early) to reject requests before routing.
 */
class ApiRateLimitSubscriber implements EventSubscriberInterface
{
    private ApiRateLimitService $rateLimitService;
    private CorePermissions $security;

    public function __construct(
        ApiRateLimitService $rateLimitService,
        CorePermissions $security
    ) {
        $this->rateLimitService = $rateLimitService;
        $this->security = $security;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 256],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();

        // Only apply rate limiting to API routes
        if (!str_starts_with($path, '/api/')) {
            return;
        }

        // Skip rate limiting for admin users
        try {
            if ($this->security->isAdmin()) {
                return;
            }
        } catch (\Throwable $e) {
            // If security check fails (e.g. no authenticated user yet for API token auth),
            // proceed with rate limiting — this is the safe default.
        }

        $identifier = $this->buildIdentifier($request);
        $endpoint = $this->normalizeEndpoint($path);

        if ($this->rateLimitService->isAllowed($identifier, $endpoint)) {
            // Request allowed — headers will be added via a response listener if needed,
            // but we set them on the request attributes for downstream use.
            $request->attributes->set('_rate_limit_remaining', $this->rateLimitService->getRemainingRequests($identifier, $endpoint));

            return;
        }

        // Rate limited — return 429
        $retryAfter = $this->rateLimitService->getRetryAfter($identifier, $endpoint);
        $remaining = $this->rateLimitService->getRemainingRequests($identifier, $endpoint);

        $response = new JsonResponse([
            'errors' => [
                [
                    'code'    => 429,
                    'message' => 'API rate limit exceeded. Please retry after the specified time.',
                ],
            ],
        ], 429);

        $response->headers->set('Retry-After', (string) $retryAfter);
        $response->headers->set('X-RateLimit-Remaining', (string) $remaining);
        $response->headers->set('X-RateLimit-Limit', (string) $this->rateLimitService->getRemainingRequests($identifier, $endpoint));
        $response->headers->set('X-RateLimit-Reset', (string) (time() + $retryAfter));

        $event->setResponse($response);
    }

    /**
     * Build a unique identifier for the requesting client.
     *
     * Combines IP address with API key (from Authorization header or query parameter)
     * to differentiate multiple API consumers behind the same IP.
     */
    private function buildIdentifier(\Symfony\Component\HttpFoundation\Request $request): string
    {
        $ip = $request->getClientIp() ?? 'unknown';

        // Extract API key from Authorization header (Bearer token) or query param
        $apiKey = '';
        $authHeader = $request->headers->get('Authorization', '');
        if (str_starts_with($authHeader, 'Bearer ')) {
            $apiKey = substr($authHeader, 7);
        } elseif ($request->query->has('access_token')) {
            $apiKey = $request->query->get('access_token', '');
        }

        if ('' !== $apiKey) {
            // Hash the API key to avoid storing credentials in the bucket table
            return $ip . ':' . hash('sha256', $apiKey);
        }

        return $ip;
    }

    /**
     * Normalize an API path to a consistent endpoint key.
     *
     * Strips numeric IDs to group requests to the same resource type.
     * e.g. /api/contacts/123 -> /api/contacts/{id}
     */
    private function normalizeEndpoint(string $path): string
    {
        // Replace numeric path segments with {id} placeholder
        return preg_replace('#/[0-9]+(?=/|$)#', '/{id}', $path) ?? $path;
    }
}
