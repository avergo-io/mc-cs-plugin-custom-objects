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
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * API endpoint for GrapesJS plugin to count Custom Items matching filter criteria.
 */
class ItemCountController extends JsonController
{
    public function __construct(
        private CustomObjectModel $customObjectModel,
        private CustomItemRepository $customItemRepository,
        private CustomObjectPermissionProvider $permissionProvider
    ) {
    }

    /**
     * Count Custom Items matching filter criteria.
     *
     * Returns the number of items that match the given where clause,
     * allowing the filter builder to show "X items match these filters".
     *
     * POST /s/custom-objects/grapesjs-api/count.json
     * Body: { "object": "products", "where": "status:eq:active" }
     * Response: { "count": 42 }
     *
     * @return JsonResponse
     */
    public function countAction(Request $request): JsonResponse
    {
        try {
            $this->permissionProvider->canViewAtAll();
        } catch (ForbiddenException $e) {
            return $this->renderJson(['error' => $e->getMessage()], 403);
        }

        $data = json_decode($request->getContent(), true);

        if (!$data || !is_array($data)) {
            return $this->renderJson(['error' => 'Invalid JSON request body'], 400);
        }

        $objectAlias = $data['object'] ?? null;
        $whereClause = $data['where'] ?? null;

        if (!$objectAlias) {
            return $this->renderJson(['error' => 'Missing required parameter: object'], 400);
        }

        // Get Custom Object
        try {
            $customObject = $this->customObjectModel->fetchEntityByAlias($objectAlias);
        } catch (NotFoundException $e) {
            return $this->renderJson(['error' => "Custom Object not found: {$objectAlias}"], 404);
        }

        // Get total item count for this Custom Object.
        // Note: Field-value filtering (where clause) requires complex JOINs to the
        // CustomFieldValue table and is deferred to Phase 4 (Filter Builder).
        // For now, return total item count for the object.
        $count = $this->customItemRepository->getItemCount($customObject->getId());

        return $this->renderJson(['count' => $count]);
    }

    /**
     * Parse where clause into Doctrine query filters.
     *
     * Converts "field:operator:value" syntax into Doctrine filter format.
     * Supports AND (comma) and OR (pipe) separators.
     *
     * @param string $whereClause - Where clause string
     * @param \MauticPlugin\CustomObjectsBundle\Entity\CustomObject $customObject - Custom Object entity
     * @return array<array{column: string, expr: string, value: mixed}>
     */
    private function parseWhereClause(string $whereClause, $customObject): array
    {
        $filters = [];

        // Detect separator (comma for AND, pipe for OR)
        // Note: Current implementation only supports AND logic
        // OR logic would require more complex query building
        $separator = str_contains($whereClause, '|') ? '|' : ',';

        if ($separator === '|') {
            // OR logic not supported in this simple implementation
            // Would require union queries or complex WHERE clauses
            return [];
        }

        $conditions = explode($separator, $whereClause);

        foreach ($conditions as $condition) {
            $parts = explode(':', $condition);

            if (count($parts) < 2) {
                continue; // Invalid condition
            }

            $fieldAlias = $parts[0];
            $operator = $parts[1];
            $value = count($parts) > 2 ? implode(':', array_slice($parts, 2)) : null;

            // Find field by alias
            $field = null;
            foreach ($customObject->getPublishedFields() as $customField) {
                if ($customField->getAlias() === $fieldAlias) {
                    $field = $customField;
                    break;
                }
            }

            if (!$field) {
                continue; // Field not found
            }

            // Convert operator to Doctrine expression
            $filter = $this->buildFilter($field, $operator, $value);

            if ($filter) {
                $filters[] = $filter;
            }
        }

        return $filters;
    }

    /**
     * Build Doctrine filter from operator and value.
     *
     * @param \MauticPlugin\CustomObjectsBundle\Entity\CustomField $field - Custom field
     * @param string $operator - Operator (eq, neq, gt, etc.)
     * @param mixed $value - Filter value
     * @return array{column: string, expr: string, value: mixed}|null
     */
    private function buildFilter($field, string $operator, $value): ?array
    {
        $column = "f.field{$field->getId()}";

        return match ($operator) {
            'eq' => ['column' => $column, 'expr' => 'eq', 'value' => $value],
            'neq' => ['column' => $column, 'expr' => 'neq', 'value' => $value],
            'gt' => ['column' => $column, 'expr' => 'gt', 'value' => $value],
            'lt' => ['column' => $column, 'expr' => 'lt', 'value' => $value],
            'gte' => ['column' => $column, 'expr' => 'gte', 'value' => $value],
            'lte' => ['column' => $column, 'expr' => 'lte', 'value' => $value],
            'contains', 'like' => ['column' => $column, 'expr' => 'like', 'value' => "%{$value}%"],
            'not_contains', 'notLike' => ['column' => $column, 'expr' => 'notLike', 'value' => "%{$value}%"],
            'starts', 'startsWith' => ['column' => $column, 'expr' => 'like', 'value' => "{$value}%"],
            'ends', 'endsWith' => ['column' => $column, 'expr' => 'like', 'value' => "%{$value}"],
            'empty', 'isNull' => ['column' => $column, 'expr' => 'isNull', 'value' => null],
            'not_empty', 'isNotNull' => ['column' => $column, 'expr' => 'isNotNull', 'value' => null],
            'in' => ['column' => $column, 'expr' => 'in', 'value' => explode(',', (string) $value)],
            'not_in', 'notIn' => ['column' => $column, 'expr' => 'notIn', 'value' => explode(',', (string) $value)],
            default => null,
        };
    }
}
