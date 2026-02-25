<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use MauticPlugin\CustomObjectsBundle\Controller\JsonController;
use MauticPlugin\CustomObjectsBundle\Entity\DataFeed;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Model\DataFeedModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

class DataFeedController extends JsonController
{
    public function __construct(
        private RequestStack $requestStack,
        private CustomObjectPermissionProvider $permissionProvider,
        private DataFeedModel $dataFeedModel
    ) {
    }

    public function listAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->renderJson(['error' => $e->getMessage()], 403);
        }

        $feeds  = $this->dataFeedModel->findAllPublished();
        $result = array_map(static fn (DataFeed $f) => [
            'alias' => $f->getAlias(),
            'name'  => $f->getName(),
            'url'   => $f->getUrl(),
        ], $feeds);

        return $this->renderJson(['feeds' => $result]);
    }

    public function fieldsAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->renderJson(['error' => $e->getMessage()], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        $alias   = $request->attributes->get('alias', '');

        $feed = $this->dataFeedModel->fetchByAlias($alias);
        if (null === $feed) {
            return $this->renderJson(['error' => 'Feed not found', 'fields' => []], 404);
        }

        $mapping = $feed->getFieldMapping();
        $fields  = [];

        if (isset($mapping['fields']) && is_array($mapping['fields'])) {
            foreach ($mapping['fields'] as $source => $target) {
                $fields[] = ['alias' => $target, 'label' => ucfirst(str_replace('_', ' ', $target))];
            }
        } else {
            // Infer fields from cached data
            $items = $this->dataFeedModel->getItems($feed, 1);
            if (!empty($items[0])) {
                foreach (array_keys($items[0]) as $key) {
                    $fields[] = ['alias' => $key, 'label' => ucfirst(str_replace('_', ' ', (string) $key))];
                }
            }
        }

        return $this->renderJson(['fields' => $fields]);
    }

    public function previewAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->renderJson(['error' => $e->getMessage()], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        $alias   = $request->attributes->get('alias', '');

        $feed = $this->dataFeedModel->fetchByAlias($alias);
        if (null === $feed) {
            return $this->renderJson(['error' => 'Feed not found', 'items' => []], 404);
        }

        $items = $this->dataFeedModel->getItems($feed, 5);

        return $this->renderJson(['items' => $items, 'count' => count($items)]);
    }
}
