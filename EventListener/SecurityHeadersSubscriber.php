<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adds Content Security Policy and security headers to Custom Objects admin pages.
 *
 * Applies to routes containing '/custom-objects/' or '/custom/' to harden
 * the email builder and API endpoints against XSS and content injection.
 */
class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', -200],
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();

        // Only apply to Custom Objects admin routes
        if (!str_contains($path, '/custom-objects/') && !str_contains($path, '/custom/object') && !str_contains($path, '/custom/field')) {
            return;
        }

        $response = $event->getResponse();

        // X-Content-Type-Options: prevent MIME sniffing
        if (!$response->headers->has('X-Content-Type-Options')) {
            $response->headers->set('X-Content-Type-Options', 'nosniff');
        }

        // X-Frame-Options: prevent clickjacking on admin pages
        if (!$response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        // Referrer-Policy: limit referrer leakage
        if (!$response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        // Permissions-Policy: restrict browser features
        if (!$response->headers->has('Permissions-Policy')) {
            $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        }

        // Content-Security-Policy for JSON API responses
        if (str_contains($path, '/grapesjs-api/')) {
            $response->headers->set(
                'Content-Security-Policy',
                "default-src 'none'; frame-ancestors 'self'"
            );
        }
    }
}
