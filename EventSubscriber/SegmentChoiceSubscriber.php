<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventSubscriber;

use Doctrine\DBAL\Connection;
use Mautic\LeadBundle\Event\LeadListFiltersChoicesEvent;
use Mautic\LeadBundle\LeadEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Cross-Object Segmentation Filter — choice registration subscriber.
 *
 * Populates the Mautic segment builder UI with filter choices derived
 * from published Custom Objects and their published Custom Fields.
 * Each field is exposed as a segment filter under the "custom_objects" group.
 *
 * The actual filtering logic is handled by SegmentFilterSubscriber.
 */
class SegmentChoiceSubscriber implements EventSubscriberInterface
{
    /** Prefix applied to every filter key so SegmentFilterSubscriber can identify its own filters. */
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
            LeadEvents::LIST_FILTERS_CHOICES_ON_GENERATE => ['onGenerateSegmentFilterChoices', 0],
        ];
    }

    public function onGenerateSegmentFilterChoices(LeadListFiltersChoicesEvent $event): void
    {
        $tablePrefix = $this->getTablePrefix();

        // Fetch all published custom objects.
        $objects = $this->connection->fetchAllAssociative(
            sprintf(
                'SELECT co.id, co.alias, co.name_singular AS name '
                . 'FROM %scustom_object co '
                . 'WHERE co.is_published = 1 '
                . 'ORDER BY co.name_singular ASC',
                $tablePrefix,
            ),
        );

        foreach ($objects as $object) {
            $objectId    = (int) $object['id'];
            $objectAlias = (string) $object['alias'];
            $objectName  = (string) $object['name'];

            // Fetch published fields for this object.
            $fields = $this->connection->fetchAllAssociative(
                sprintf(
                    'SELECT cf.id, cf.alias, cf.label '
                    . 'FROM %scustom_field cf '
                    . 'WHERE cf.custom_object_id = ? AND cf.is_published = 1 '
                    . 'ORDER BY cf.field_order ASC',
                    $tablePrefix,
                ),
                [$objectId],
            );

            foreach ($fields as $field) {
                $fieldId    = (int) $field['id'];
                $fieldAlias = (string) $field['alias'];
                $fieldLabel = (string) $field['label'];

                $filterKey = self::FIELD_PREFIX . $objectAlias . '_' . $fieldAlias;

                $event->addChoice(
                    'custom_objects',
                    $filterKey,
                    [
                        'label'      => $objectName . ': ' . $fieldLabel,
                        'properties' => [
                            'type'      => 'text',
                            'object_id' => $objectId,
                            'field_id'  => $fieldId,
                        ],
                        'operators' => [
                            'eq'       => 'equals',
                            'neq'      => 'not equal',
                            'like'     => 'contains',
                            'notLike'  => 'does not contain',
                            'empty'    => 'is empty',
                            'notEmpty' => 'is not empty',
                        ],
                        'object' => 'custom_object_data',
                    ],
                );
            }
        }
    }

    private function getTablePrefix(): string
    {
        $params = $this->connection->getParams();

        return (string) ($params['prefix'] ?? (defined('MAUTIC_TABLE_PREFIX') ? MAUTIC_TABLE_PREFIX : ''));
    }
}
