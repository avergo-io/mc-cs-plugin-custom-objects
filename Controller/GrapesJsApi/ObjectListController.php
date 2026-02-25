<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use MauticPlugin\CustomObjectsBundle\Controller\JsonController;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * API endpoint for GrapesJS plugin to fetch list of Custom Objects.
 */
class ObjectListController extends JsonController
{
    public function __construct(
        private CustomObjectModel $customObjectModel,
        private CustomObjectPermissionProvider $permissionProvider
    ) {
    }

    /**
     * Returns JSON list of all published Custom Objects.
     * Used by GrapesJS plugin to populate object selection dropdown.
     *
     * @return JsonResponse
     */
    public function listAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->renderJson(['error' => $e->getMessage()], 403);
        }

        $objects = $this->customObjectModel->getEntities([
            'filter' => ['force' => [['column' => 'CustomObject.isPublished', 'expr' => 'eq', 'value' => true]]],
            'orderBy' => 'CustomObject.namePlural',
            'orderByDir' => 'ASC',
        ]);

        $data = [];
        foreach ($objects as $object) {
            $data[] = [
                'id' => $object->getId(),
                'alias' => $object->getAlias(),
                'nameSingular' => $object->getNameSingular(),
                'namePlural' => $object->getNamePlural(),
                'fieldCount' => $object->getPublishedFields()->count(),
            ];
        }

        return $this->renderJson(['objects' => $data]);
    }
}
