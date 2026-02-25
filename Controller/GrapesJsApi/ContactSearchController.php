<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\CustomObjectsBundle\Controller\JsonController;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use Symfony\Component\HttpFoundation\JsonResponse;

use Symfony\Component\HttpFoundation\Request;

/**
 * API endpoint for GrapesJS plugin to search contacts.
 * Used by contact preview selector to find contacts for token preview.
 */
class ContactSearchController extends JsonController
{
    public function __construct(
        private LeadModel $leadModel,
        private CustomObjectPermissionProvider $permissionProvider
    ) {
    }

    /**
     * Search for contacts by query string.
     *
     * Searches in contact email, firstname, lastname, and company name.
     * Returns minimal contact data needed for preview selection.
     *
     * GET /s/custom-objects/grapesjs-api/contacts/search.json?q={query}&limit={limit}
     *
     * @return JsonResponse
     */
    public function searchAction(Request $request): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->renderJson(['error' => $e->getMessage()], 403);
        }

        $query = trim($request->query->get('q', ''));
        $limit = min((int) $request->query->get('limit', 10), 50);

        // If no query, return empty results
        if (empty($query)) {
            return $this->renderJson(['contacts' => []]);
        }

        // Use LeadModel's built-in lookup which handles aliases correctly
        $contacts = $this->leadModel->getLookupResults('lead', $query, 0, $limit);

        // Format response - getLookupResults returns [id => label] format
        $data = [];
        foreach ($contacts as $contactRow) {
            $contactId = $contactRow['value'] ?? ($contactRow['id'] ?? null);
            if (!$contactId) {
                continue;
            }
            $data[] = [
                'id'        => (int) $contactId,
                'email'     => $contactRow['label'] ?? '',
                'firstname' => '',
                'lastname'  => '',
                'company'   => '',
            ];
        }

        return $this->renderJson(['contacts' => $data]);
    }
}
