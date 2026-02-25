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
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemModel;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * API endpoint for GrapesJS plugin to preview email modules with real data.
 *
 * Fetches actual Custom Object item data and returns it in a format
 * that the GrapesJS module preview can use. This enables live preview
 * of modules with real data before sending.
 */
class ModulePreviewController extends JsonController
{
    public function __construct(
        private RequestStack $requestStack,
        private CustomObjectModel $customObjectModel,
        private CustomItemModel $customItemModel,
        private CustomObjectPermissionProvider $permissionProvider
    ) {
    }

    /**
     * Preview a module with real Custom Object data.
     *
     * POST /s/custom-objects/grapesjs-api/modules/preview.json
     *
     * Request body:
     *   - objectAlias (string, required): Custom Object alias
     *   - fields (array, optional): Field aliases to include (default: all)
     *   - contactId (int, optional): Contact ID to scope items to
     *   - limit (int, optional): Max items to return (default: 1)
     *   - order (string, optional): 'latest' or 'oldest' (default: 'latest')
     *
     * @return JsonResponse
     */
    public function previewAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->renderJson(['error' => $e->getMessage()], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        $objectAlias = $request->request->get('objectAlias', '');
        $requestedFields = $request->request->all('fields') ?: [];
        $contactId = (int) $request->request->get('contactId', 0);
        $limit = min((int) $request->request->get('limit', 1), 20);
        $order = $request->request->get('order', 'latest');

        if (empty($objectAlias)) {
            return $this->renderJson(['error' => 'objectAlias is required'], 400);
        }

        // Fetch the Custom Object
        try {
            $customObject = $this->customObjectModel->fetchEntityByAlias($objectAlias);
        } catch (NotFoundException $e) {
            return $this->renderJson([
                'error' => sprintf('Custom Object "%s" not found', $objectAlias),
            ], 404);
        }

        // Build field index
        $fieldMap = [];
        foreach ($customObject->getPublishedFields() as $field) {
            $fieldMap[$field->getAlias()] = [
                'id' => $field->getId(),
                'alias' => $field->getAlias(),
                'label' => $field->getLabel(),
                'type' => $field->getType(),
            ];
        }

        // Filter to requested fields (or all)
        $selectedFields = $fieldMap;
        if (!empty($requestedFields)) {
            $selectedFields = array_intersect_key($fieldMap, array_flip($requestedFields));
        }

        // Fetch items
        $orderDir = ($order === 'oldest') ? 'ASC' : 'DESC';
        try {
            $tableAlias = $this->customItemModel->getRepository()->getTableAlias();
            $items = $this->customItemModel->getEntities([
                'filter' => [
                    'force' => [
                        [
                            'column' => $tableAlias.'.customObject',
                            'expr' => 'eq',
                            'value' => $customObject->getId(),
                        ],
                    ],
                ],
                'orderBy' => $tableAlias.'.id',
                'orderByDir' => $orderDir,
                'limit' => $limit,
            ]);
        } catch (\Exception $e) {
            return $this->renderJson([
                'error' => 'Failed to fetch items',
                'details' => $e->getMessage(),
            ], 500);
        }

        // Build response with item data
        $itemsData = [];
        foreach ($items as $item) {
            // Populate custom field values (not loaded by getEntities)
            $this->customItemModel->populateCustomFields($item);

            $itemData = [
                'id' => $item->getId(),
                'name' => $item->getName(),
            ];

            // Add custom field values
            foreach ($selectedFields as $fieldAlias => $fieldInfo) {
                try {
                    $fieldValue = $item->findCustomFieldValueForFieldAlias($fieldAlias);
                    $itemData[$fieldAlias] = $fieldValue ? $fieldValue->getValue() : null;
                } catch (\Exception $e) {
                    $itemData[$fieldAlias] = null;
                }
            }

            $itemsData[] = $itemData;
        }

        return $this->renderJson([
            'object' => [
                'alias' => $customObject->getAlias(),
                'nameSingular' => $customObject->getNameSingular(),
                'namePlural' => $customObject->getNamePlural(),
            ],
            'fields' => array_values($selectedFields),
            'items' => $itemsData,
            'totalItems' => count($itemsData),
            'limit' => $limit,
            'order' => $order,
        ]);
    }
}
