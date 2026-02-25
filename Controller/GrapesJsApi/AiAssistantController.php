<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Service\AiContentAssistant;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * AI Content Assistant API endpoints.
 *
 * GET  /s/custom-objects/grapesjs-api/ai/suggestions.json — Token autocomplete
 * POST /s/custom-objects/grapesjs-api/ai/validate.json    — Validate + fix tokens
 * POST /s/custom-objects/grapesjs-api/ai/analyze.json     — Analyze email content
 * GET  /s/custom-objects/grapesjs-api/ai/subjects.json    — Subject line suggestions
 */
class AiAssistantController extends AbstractController
{
    private RequestStack $requestStack;
    private CustomObjectPermissionProvider $permissionProvider;
    private AiContentAssistant $assistant;

    public function __construct(
        RequestStack $requestStack,
        CustomObjectPermissionProvider $permissionProvider,
        AiContentAssistant $assistant
    ) {
        $this->requestStack = $requestStack;
        $this->permissionProvider = $permissionProvider;
        $this->assistant = $assistant;
    }

    public function suggestionsAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied'], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        $partial = $request ? $request->query->get('q', '') : '';
        $contactId = $request ? $request->query->getInt('contactId', 0) : 0;

        $suggestions = $this->assistant->getSuggestions(
            $partial,
            $contactId > 0 ? $contactId : null
        );

        return new JsonResponse([
            'suggestions' => $suggestions,
            'count' => count($suggestions),
        ]);
    }

    public function validateAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied'], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        $data = $request ? json_decode($request->getContent(), true) : [];
        $token = $data['token'] ?? '';

        if (empty($token)) {
            return new JsonResponse(['error' => 'token is required'], 400);
        }

        $result = $this->assistant->validateAndFix($token);

        return new JsonResponse($result);
    }

    public function analyzeAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied'], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        $data = $request ? json_decode($request->getContent(), true) : [];
        $html = $data['html'] ?? '';

        if (empty($html)) {
            return new JsonResponse(['error' => 'html is required'], 400);
        }

        $analysis = $this->assistant->analyzeContent($html);

        return new JsonResponse($analysis);
    }

    public function subjectsAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Permission denied'], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        $alias = $request ? $request->query->get('alias', '') : '';
        $contactId = $request ? $request->query->getInt('contactId', 0) : 0;

        if (empty($alias)) {
            return new JsonResponse(['error' => 'alias parameter required'], 400);
        }

        $subjects = $this->assistant->suggestSubjectLines(
            $alias,
            $contactId > 0 ? $contactId : null
        );

        return new JsonResponse([
            'subjects' => $subjects,
            'count' => count($subjects),
        ]);
    }
}
