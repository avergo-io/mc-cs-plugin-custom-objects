<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Service\GdprComplianceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * GDPR compliance API endpoints.
 *
 * GET  /s/custom-objects/grapesjs-api/gdpr/export/{contactId}.json — SAR export
 * POST /s/custom-objects/grapesjs-api/gdpr/erase/{contactId}.json — Right to erasure
 * GET  /s/custom-objects/grapesjs-api/gdpr/inventory.json — PII field inventory
 */
class GdprController extends AbstractController
{
    private RequestStack $requestStack;
    private CustomObjectPermissionProvider $permissionProvider;
    private GdprComplianceService $gdprService;

    public function __construct(
        RequestStack $requestStack,
        CustomObjectPermissionProvider $permissionProvider,
        GdprComplianceService $gdprService
    ) {
        $this->requestStack = $requestStack;
        $this->permissionProvider = $permissionProvider;
        $this->gdprService = $gdprService;
    }

    public function exportAction(int $contactId): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied'], 403);
        }

        $data = $this->gdprService->exportContactData($contactId);

        return new JsonResponse($data);
    }

    public function eraseAction(int $contactId): JsonResponse
    {
        try {
            $this->permissionProvider->canEditAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied — edit rights required'], 403);
        }

        $result = $this->gdprService->eraseContactData($contactId);

        return new JsonResponse([
            'success' => true,
            'contact_id' => $contactId,
            'result' => $result,
        ]);
    }

    public function inventoryAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied'], 403);
        }

        $inventory = $this->gdprService->getDataInventory();

        return new JsonResponse([
            'fields' => $inventory,
            'total' => count($inventory),
            'pii_high' => count(array_filter($inventory, fn ($f) => 'high' === $f['pii_risk'])),
            'pii_medium' => count(array_filter($inventory, fn ($f) => 'medium' === $f['pii_risk'])),
        ]);
    }
}
