<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Service\BiConnectorService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * BI Connector API endpoints.
 *
 * GET /s/custom-objects/grapesjs-api/bi/metrics     — Prometheus metrics
 * GET /s/custom-objects/grapesjs-api/bi/export.json  — Data export (JSON/CSV)
 * GET /s/custom-objects/grapesjs-api/bi/analytics.json — Usage analytics
 */
class BiConnectorController extends AbstractController
{
    private RequestStack $requestStack;
    private CustomObjectPermissionProvider $permissionProvider;
    private BiConnectorService $biService;

    public function __construct(
        RequestStack $requestStack,
        CustomObjectPermissionProvider $permissionProvider,
        BiConnectorService $biService
    ) {
        $this->requestStack = $requestStack;
        $this->permissionProvider = $permissionProvider;
        $this->biService = $biService;
    }

    /**
     * Prometheus-compatible metrics endpoint.
     */
    public function metricsAction(): Response
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new Response('Permission denied', 403);
        }

        $metrics = $this->biService->getPrometheusMetrics();

        return new Response($metrics, 200, [
            'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
        ]);
    }

    /**
     * Data export endpoint.
     */
    public function exportAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied'], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        $format = $request ? $request->query->get('format', 'json') : 'json';
        $alias = $request ? $request->query->get('alias') : null;
        $limit = $request ? $request->query->getInt('limit', 10000) : 10000;

        $result = $this->biService->exportData($format, $alias, $limit);

        if ('csv' === $format) {
            return new JsonResponse(null, 200, [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="custom_objects_export.csv"',
            ]);
        }

        return new JsonResponse($result);
    }

    /**
     * Usage analytics endpoint.
     */
    public function analyticsAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied'], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        $days = $request ? $request->query->getInt('days', 30) : 30;

        $analytics = $this->biService->getUsageAnalytics(min($days, 365));

        return new JsonResponse($analytics);
    }
}
