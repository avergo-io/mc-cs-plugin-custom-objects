<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi;

use MauticPlugin\CustomObjectsBundle\Controller\JsonController;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Helper\TokenParser;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * API endpoint for GrapesJS plugin to validate token syntax and references.
 */
class TokenValidationController extends JsonController
{
    public function __construct(
        private RequestStack $requestStack,
        private TokenParser $tokenParser,
        private CustomObjectModel $customObjectModel,
        private CustomObjectPermissionProvider $permissionProvider
    ) {
    }

    /**
     * Validates token string, checking syntax and that referenced objects/fields exist.
     * Used by GrapesJS plugin to validate before inserting token into email.
     *
     * @return JsonResponse
     */
    public function validateAction(): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->renderJson(['error' => $e->getMessage()], 403);
        }

        $request = $this->requestStack->getCurrentRequest();
        $tokenString = $request->request->get('token', '');

        if (empty($tokenString)) {
            return $this->renderJson([
                'valid' => false,
                'errors' => ['Token string is required'],
            ], 400);
        }

        $errors = [];

        // Step 1: Parse token syntax
        try {
            $tokens = $this->tokenParser->findTokens($tokenString);
        } catch (\Exception $e) {
            return $this->renderJson([
                'valid' => false,
                'errors' => ['Token parsing failed: '.$e->getMessage()],
            ]);
        }

        if ($tokens->isEmpty()) {
            return $this->renderJson([
                'valid' => false,
                'errors' => ['Invalid token format. Expected: {custom-object=alias:field | options}'],
            ]);
        }

        $token = $tokens->first();
        $customObject = null;

        // Step 2: Validate Custom Object exists
        try {
            $customObject = $this->customObjectModel->fetchEntityByAlias($token->getCustomObjectAlias());
        } catch (NotFoundException $e) {
            $errors[] = sprintf(
                'Custom Object with alias "%s" not found',
                $token->getCustomObjectAlias()
            );
        }

        // Step 3: Validate Custom Field(s) exist on the object
        if ($customObject instanceof CustomObject) {
            // Support multi-field aliases (comma-separated, e.g. "name,price")
            $fieldAliasStr = $token->getCustomFieldAlias();
            $fieldAliases  = str_contains($fieldAliasStr, ',')
                ? array_map('trim', explode(',', $fieldAliasStr))
                : [$fieldAliasStr];

            foreach ($fieldAliases as $singleAlias) {
                // 'name' is a built-in column on CustomItem, not a custom field
                if ('name' === $singleAlias) {
                    continue;
                }

                $fieldExists = false;
                foreach ($customObject->getPublishedFields() as $field) {
                    if ($field->getAlias() === $singleAlias) {
                        $fieldExists = true;
                        break;
                    }
                }

                if (!$fieldExists) {
                    $errors[] = sprintf(
                        'Field with alias "%s" not found on Custom Object "%s"',
                        $singleAlias,
                        $token->getCustomObjectAlias()
                    );
                }
            }
        }

        if (empty($errors)) {
            return $this->renderJson([
                'valid' => true,
                'errors' => [],
                'token' => [
                    'objectAlias' => $token->getCustomObjectAlias(),
                    'fieldAlias' => $token->getCustomFieldAlias(),
                    'limit' => $token->getLimit(),
                    'order' => $token->getOrder(),
                    'format' => $token->getFormat(),
                ],
            ]);
        }

        return $this->renderJson([
            'valid' => false,
            'errors' => $errors,
        ]);
    }
}
