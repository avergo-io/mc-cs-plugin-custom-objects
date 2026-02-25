<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use Doctrine\ORM\EntityManagerInterface;
use MauticPlugin\CustomObjectsBundle\Controller\JsonController;
use MauticPlugin\CustomObjectsBundle\Entity\SavedModuleTemplate;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * API endpoints for saving/loading reusable GrapesJS module templates.
 *
 * Allows marketers to save configured modules (with all trait values)
 * as reusable templates that appear in the GrapesJS block sidebar.
 */
class SavedModuleTemplateController extends JsonController
{
    public function __construct(
        private RequestStack $requestStack,
        private EntityManagerInterface $entityManager
    ) {
    }

    /**
     * List all saved module templates.
     *
     * GET /s/custom-objects/grapesjs-api/module-templates.json
     */
    public function listAction(): JsonResponse
    {
        $repo = $this->entityManager->getRepository(SavedModuleTemplate::class);
        $templates = $repo->findBy([], ['dateAdded' => 'DESC']);

        $result = [];
        foreach ($templates as $template) {
            $result[] = $template->toArray();
        }

        return new JsonResponse([
            'success' => true,
            'templates' => $result,
            'total' => count($result),
        ]);
    }

    /**
     * Save a new module template.
     *
     * POST /s/custom-objects/grapesjs-api/module-templates.json
     *
     * Request body (JSON):
     *   - name (string, required)
     *   - moduleTypeId (string, required)
     *   - traitValues (object, required)
     *   - category (string, optional)
     *   - thumbnailHtml (string, optional)
     */
    public function createAction(): JsonResponse
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request) {
            return new JsonResponse(['success' => false, 'error' => 'No request available.'], 400);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            $data = $request->request->all();
        }

        $name = trim($data['name'] ?? '');
        $moduleTypeId = trim($data['moduleTypeId'] ?? '');

        if ('' === $name) {
            return new JsonResponse(['success' => false, 'error' => 'Template name is required.'], 400);
        }

        if ('' === $moduleTypeId) {
            return new JsonResponse(['success' => false, 'error' => 'Module type ID is required.'], 400);
        }

        $template = new SavedModuleTemplate();
        $template->setName($name)
            ->setModuleTypeId($moduleTypeId)
            ->setTraitValues($data['traitValues'] ?? [])
            ->setCategory($data['category'] ?? 'Saved Templates')
            ->setThumbnailHtml($data['thumbnailHtml'] ?? null)
            ->setDateAdded(new \DateTime())
            ->setIsShared(true);

        $this->entityManager->persist($template);
        $this->entityManager->flush();

        return new JsonResponse([
            'success' => true,
            'template' => $template->toArray(),
        ], 201);
    }

    /**
     * Delete a saved module template.
     *
     * DELETE /s/custom-objects/grapesjs-api/module-templates/{id}.json
     */
    public function deleteAction(int $id): JsonResponse
    {
        $repo = $this->entityManager->getRepository(SavedModuleTemplate::class);
        $template = $repo->find($id);

        if (null === $template) {
            return new JsonResponse(['success' => false, 'error' => 'Template not found.'], 404);
        }

        $this->entityManager->remove($template);
        $this->entityManager->flush();

        return new JsonResponse(['success' => true]);
    }
}
