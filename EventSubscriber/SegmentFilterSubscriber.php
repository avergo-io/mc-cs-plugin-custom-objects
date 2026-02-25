<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventSubscriber;

use Doctrine\DBAL\Connection;
use Mautic\LeadBundle\Event\LeadListFilteringEvent;
use Mautic\LeadBundle\LeadEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Cross-Object Segmentation Filter — filtering subscriber.
 *
 * Handles the actual SQL generation when Mautic evaluates a segment
 * that contains a custom-object field filter. Listens to the
 * LIST_FILTERS_ON_FILTERING event fired by ContactSegmentQueryBuilder.
 *
 * The matching filter choices are registered by SegmentChoiceSubscriber.
 */
class SegmentFilterSubscriber implements EventSubscriberInterface
{
    /** Prefix used by SegmentChoiceSubscriber for filter field keys. */
    private const FIELD_PREFIX = 'co_';

    private Connection $connection;

    public function __construct(Connection $connection)
    {
        $this->connection = $connection;
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            LeadEvents::LIST_FILTERS_ON_FILTERING => ['onListFiltering', 0],
        ];
    }

    public function onListFiltering(LeadListFilteringEvent $event): void
    {
        $details = $event->getDetails();

        // Only handle filters registered by our SegmentChoiceSubscriber.
        // Those filters always carry 'custom_object_data' as the object value.
        if (($details['object'] ?? '') !== 'custom_object_data') {
            return;
        }

        $field = $details['field'] ?? '';

        // Sanity check: our filter keys always start with 'co_'
        if (!str_starts_with($field, self::FIELD_PREFIX)) {
            return;
        }

        $properties = $details['properties'] ?? [];
        $objectId   = (int) ($properties['object_id'] ?? 0);
        $fieldId    = (int) ($properties['field_id'] ?? 0);
        $operator   = $details['operator'] ?? 'eq';
        $value      = $details['filter'] ?? ($properties['filter'] ?? '');

        if ($objectId === 0 || $fieldId === 0) {
            return;
        }

        $tablePrefix = $this->getTablePrefix();
        $paramName   = 'co_filter_' . $fieldId . '_' . mt_rand(1000, 9999);
        $sqlOperator = $this->getSqlOperator($operator);

        // Build the sub-query: contacts linked to custom items whose field value matches.
        $subQuery = $this->buildSubQuery(
            $tablePrefix,
            $objectId,
            $fieldId,
            $sqlOperator,
            $paramName,
            $operator,
        );

        // Bind parameters on the main QueryBuilder so the sub-query can reference them.
        $qb = $event->getQueryBuilder();

        if (!in_array($operator, ['empty', 'notEmpty'], true)) {
            $qb->setParameter($paramName, $this->getParameterValue($operator, (string) $value));
        }

        // setSubQuery() also calls setFilteringStatus(true) internally.
        $leadsAlias = $event->getLeadsTableAlias();
        $event->setSubQuery("{$leadsAlias}.id IN ({$subQuery})");
    }

    /**
     * Build a SQL sub-query that finds contact IDs linked to custom items
     * whose field value satisfies the given condition.
     */
    private function buildSubQuery(
        string $tablePrefix,
        int $objectId,
        int $fieldId,
        string $sqlOperator,
        string $paramName,
        string $operator,
    ): string {
        // For empty/notEmpty operators the WHERE condition changes.
        if ($operator === 'empty') {
            return sprintf(
                'SELECT DISTINCT xref.contact_id '
                . 'FROM %scustom_item_xref_contact xref '
                . 'INNER JOIN %scustom_item ci ON ci.id = xref.custom_item_id AND ci.custom_object_id = %d '
                . 'LEFT JOIN %scustom_field_value_varchar cfv ON cfv.custom_item_id = ci.id AND cfv.custom_field_id = %d '
                . 'WHERE cfv.value IS NULL',
                $tablePrefix,
                $tablePrefix,
                $objectId,
                $tablePrefix,
                $fieldId,
            );
        }

        if ($operator === 'notEmpty') {
            return sprintf(
                'SELECT DISTINCT xref.contact_id '
                . 'FROM %scustom_item_xref_contact xref '
                . 'INNER JOIN %scustom_item ci ON ci.id = xref.custom_item_id AND ci.custom_object_id = %d '
                . 'INNER JOIN %scustom_field_value_varchar cfv ON cfv.custom_item_id = ci.id AND cfv.custom_field_id = %d '
                . 'WHERE cfv.value IS NOT NULL AND cfv.value != \'\'',
                $tablePrefix,
                $tablePrefix,
                $objectId,
                $tablePrefix,
                $fieldId,
            );
        }

        return sprintf(
            'SELECT DISTINCT xref.contact_id '
            . 'FROM %scustom_item_xref_contact xref '
            . 'INNER JOIN %scustom_item ci ON ci.id = xref.custom_item_id AND ci.custom_object_id = %d '
            . 'INNER JOIN %scustom_field_value_varchar cfv ON cfv.custom_item_id = ci.id AND cfv.custom_field_id = %d '
            . 'WHERE cfv.value %s :%s',
            $tablePrefix,
            $tablePrefix,
            $objectId,
            $tablePrefix,
            $fieldId,
            $sqlOperator,
            $paramName,
        );
    }

    private function getSqlOperator(string $operator): string
    {
        return match ($operator) {
            'eq', '='          => '=',
            'neq', '!='       => '!=',
            'gt', '>'         => '>',
            'gte', '>='       => '>=',
            'lt', '<'         => '<',
            'lte', '<='       => '<=',
            'like', 'contains' => 'LIKE',
            'notLike'         => 'NOT LIKE',
            'empty'           => 'IS NULL',
            'notEmpty'        => 'IS NOT NULL',
            default           => '=',
        };
    }

    private function getParameterValue(string $operator, string $value): string
    {
        if (in_array($operator, ['like', 'contains', 'notLike'], true)) {
            return '%' . $value . '%';
        }

        return $value;
    }

    private function getTablePrefix(): string
    {
        $params = $this->connection->getParams();

        return (string) ($params['prefix'] ?? (defined('MAUTIC_TABLE_PREFIX') ? MAUTIC_TABLE_PREFIX : ''));
    }
}
