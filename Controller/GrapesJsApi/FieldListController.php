<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use MauticPlugin\CustomObjectsBundle\Controller\JsonController;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * API endpoint for GrapesJS plugin to fetch fields for a specific Custom Object.
 */
class FieldListController extends JsonController
{
    public function __construct(
        private CustomObjectModel $customObjectModel,
        private CustomObjectPermissionProvider $permissionProvider
    ) {
    }

    /**
     * Returns JSON list of fields for the specified Custom Object.
     * Used by GrapesJS plugin to populate field selection dropdown.
     *
     * @param string $alias The Custom Object alias (e.g., 'property', 'customer')
     *
     * @return JsonResponse
     */
    public function listAction(string $alias): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
            $customObject = $this->customObjectModel->fetchEntityByAlias($alias);
        } catch (ForbiddenException $e) {
            return $this->renderJson(['error' => $e->getMessage()], 403);
        } catch (NotFoundException $e) {
            return $this->renderJson([
                'error' => sprintf('Custom Object with alias "%s" not found', $alias),
            ], 404);
        }

        $fields = [];
        foreach ($customObject->getPublishedFields() as $field) {
            $fields[] = [
                'id' => $field->getId(),
                'alias' => $field->getAlias(),
                'label' => $field->getLabel(),
                'type' => $field->getType(),
                'required' => $field->isRequired(),
                'order' => $field->getOrder(),
            ];
        }

        return $this->renderJson([
            'object' => [
                'id' => $customObject->getId(),
                'alias' => $customObject->getAlias(),
                'nameSingular' => $customObject->getNameSingular(),
                'namePlural' => $customObject->getNamePlural(),
            ],
            'fields' => $fields,
        ]);
    }
}
