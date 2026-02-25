<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use MauticPlugin\CustomObjectsBundle\Controller\JsonController;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\TokenParsingException;
use MauticPlugin\CustomObjectsBundle\Helper\TokenParser;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * API endpoint for GrapesJS plugin to preview token rendering.
 */
class TokenPreviewController extends JsonController
{
    public function __construct(
        private RequestStack $requestStack,
        private TokenParser $tokenParser,
        private CustomObjectPermissionProvider $permissionProvider
    ) {
    }

    /**
     * Validates token syntax and returns structural preview.
     * Used by GrapesJS plugin to show users what will be rendered.
     *
     * Note: Actual token rendering requires a contact context, which is not available
     * in the email builder. This endpoint validates syntax and shows structure only.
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
        $tokenString = $request->request->get('token', '');

        if (empty($tokenString)) {
            return $this->renderJson(['error' => 'Token string is required'], 400);
        }

        // Parse the token to validate structure
        try {
            $tokens = $this->tokenParser->findTokens($tokenString);
        } catch (TokenParsingException $e) {
            return $this->renderJson([
                'error' => 'Token parsing failed',
                'details' => $e->getParseError() ?? $e->getMessage(),
                'token' => $e->getTokenString(),
            ], 400);
        } catch (\Exception $e) {
            // Generic fallback for unexpected errors
            return $this->renderJson([
                'error' => 'Unexpected error during token parsing',
                'details' => $e->getMessage(),
            ], 500);
        }

        if ($tokens->isEmpty()) {
            return $this->renderJson([
                'error' => 'Invalid token format',
                'hint' => 'Token must match: {custom-object=alias:field | options}',
            ], 400);
        }

        $token = $tokens->first();

        return $this->renderJson([
            'valid' => true,
            'parsed' => [
                'objectAlias' => $token->getCustomObjectAlias(),
                'fieldAlias' => $token->getCustomFieldAlias(),
                'limit' => $token->getLimit(),
                'order' => $token->getOrder(),
                'format' => $token->getFormat(),
                'where' => $token->getWhere(),
                'defaultValue' => $token->getDefaultValue(),
            ],
            'preview' => sprintf(
                '<div class="custom-object-preview">'.
                '<strong>Custom Object:</strong> %s<br>'.
                '<strong>Field:</strong> %s<br>'.
                '<em>Note: Actual values will be rendered when email is sent to a contact.</em>'.
                '</div>',
                htmlspecialchars($token->getCustomObjectAlias(), ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($token->getCustomFieldAlias(), ENT_QUOTES, 'UTF-8')
            ),
        ]);
    }
}
