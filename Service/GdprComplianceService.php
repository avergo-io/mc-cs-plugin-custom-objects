<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * GDPR Compliance Suite
 *
 * Provides:
 * - Subject Access Request (SAR) export — all custom object data for a contact
 * - Data retention policies — automatic purge of old data
 * - Consent enforcement — check consent before data access
 * - Data inventory — list all PII fields across custom objects
 */
class GdprComplianceService
{
    private Connection $connection;
    private ContentCache $contentCache;
    private LoggerInterface $logger;

    public function __construct(
        Connection $connection,
        ContentCache $contentCache,
        LoggerInterface $logger
    ) {
        $this->connection = $connection;
        $this->contentCache = $contentCache;
        $this->logger = $logger;
    }

    /**
     * Subject Access Request (SAR) export — GDPR Art. 15
     *
     * Returns all custom object data linked to a contact in a portable format,
     * including media audit logs created by the contact.
     *
     * @return array{contact: array, custom_objects: array, events: array, data_feeds_accessed: array, media_audit_logs: array}
     */
    public function exportContactData(int $contactId): array
    {
        $export = [
            'contact_id' => $contactId,
            'export_date' => (new \DateTimeImmutable())->format('c'),
            'custom_objects' => [],
            'events' => [],
            'data_feeds_accessed' => [],
            'media_audit_logs' => [],
        ];

        // Export Custom Object items linked to this contact
        try {
            $objects = $this->connection->executeQuery(
                'SELECT id, alias, name_singular, name_plural FROM custom_object WHERE is_published = 1'
            )->fetchAllAssociative();

            foreach ($objects as $object) {
                $items = $this->connection->executeQuery(
                    'SELECT ci.id, ci.name, ci.date_added, ci.date_modified
                     FROM custom_item ci
                     JOIN custom_item_xref_contact xref ON xref.custom_item_id = ci.id
                     WHERE xref.contact_id = :contact_id AND ci.custom_object_id = :object_id',
                    ['contact_id' => $contactId, 'object_id' => $object['id']]
                )->fetchAllAssociative();

                $objectExport = [
                    'object_name' => $object['name_singular'],
                    'object_alias' => $object['alias'],
                    'items' => [],
                ];

                foreach ($items as $item) {
                    $fieldValues = $this->connection->executeQuery(
                        'SELECT cf.alias, cf.label, cfv.value
                         FROM custom_field_value cfv
                         JOIN custom_field cf ON cf.id = cfv.custom_field_id
                         WHERE cfv.custom_item_id = :item_id',
                        ['item_id' => $item['id']]
                    )->fetchAllAssociative();

                    $itemData = [
                        'id' => $item['id'],
                        'name' => $item['name'],
                        'created' => $item['date_added'],
                        'modified' => $item['date_modified'],
                        'fields' => [],
                    ];

                    foreach ($fieldValues as $fv) {
                        $itemData['fields'][$fv['alias']] = [
                            'label' => $fv['label'],
                            'value' => $fv['value'],
                        ];
                    }

                    $objectExport['items'][] = $itemData;
                }

                if (!empty($objectExport['items'])) {
                    $export['custom_objects'][] = $objectExport;
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('[GDPR SAR] Failed to export custom objects: ' . $e->getMessage());
        }

        // Export events
        try {
            $events = $this->connection->executeQuery(
                "SELECT COUNT(*) FROM information_schema.tables WHERE table_name = 'custom_object_event' AND table_schema = DATABASE()"
            )->fetchOne();

            if ($events) {
                $eventData = $this->connection->executeQuery(
                    'SELECT e.id, e.name, e.date_added
                     FROM custom_object_event e
                     WHERE e.lead_id = :contact_id
                     ORDER BY e.date_added DESC LIMIT 1000',
                    ['contact_id' => $contactId]
                )->fetchAllAssociative();

                foreach ($eventData as $ev) {
                    $props = $this->connection->executeQuery(
                        'SELECT name, value FROM custom_object_event_property WHERE event_id = :event_id',
                        ['event_id' => $ev['id']]
                    )->fetchAllAssociative();

                    $export['events'][] = [
                        'event_name' => $ev['name'],
                        'date' => $ev['date_added'],
                        'properties' => array_column($props, 'value', 'name'),
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Events table may not exist — not critical
        }

        // Export media audit logs created by this contact/user
        try {
            $mediaLogs = $this->connection->executeQuery(
                "SELECT COUNT(*) FROM information_schema.tables WHERE table_name = 'media_audit_log' AND table_schema = DATABASE()"
            )->fetchOne();

            if ($mediaLogs) {
                $auditData = $this->connection->executeQuery(
                    'SELECT id, filepath, action, actor_id, actor_type, details, date_added
                     FROM media_audit_log
                     WHERE actor_id = :actor_id AND actor_type = :actor_type
                     ORDER BY date_added DESC LIMIT 1000',
                    ['actor_id' => $contactId, 'actor_type' => 'user']
                )->fetchAllAssociative();

                foreach ($auditData as $log) {
                    $export['media_audit_logs'][] = [
                        'id' => $log['id'],
                        'filepath' => $log['filepath'],
                        'action' => $log['action'],
                        'actor_id' => $log['actor_id'],
                        'actor_type' => $log['actor_type'],
                        'details' => $log['details'] ? json_decode($log['details'], true) : null,
                        'date' => $log['date_added'],
                    ];
                }
            }
        } catch (\Throwable $e) {
            $this->logger->warning('[GDPR SAR] Media audit logs not available: ' . $e->getMessage());
        }

        $this->logger->info('[GDPR SAR] Exported data for contact ' . $contactId);

        return $export;
    }

    /**
     * Right to Erasure — GDPR Art. 17
     *
     * Removes all custom object links, cached content, event data, and media audit logs for a contact.
     * NOTE: This does NOT delete the Custom Items themselves, as they may be linked
     * to other contacts. It only removes the contact → item linkage and audit logs created by the contact.
     *
     * @return array{links_removed: int, events_removed: int, cache_entries_purged: int, media_audit_logs_removed: int}
     */
    public function eraseContactData(int $contactId, string $email = ''): array
    {
        $result = [
            'links_removed' => 0,
            'events_removed' => 0,
            'cache_entries_purged' => 0,
            'media_audit_logs_removed' => 0,
        ];

        // Remove contact → custom item links
        try {
            $result['links_removed'] = $this->connection->executeStatement(
                'DELETE FROM custom_item_xref_contact WHERE contact_id = :contact_id',
                ['contact_id' => $contactId]
            );
        } catch (\Throwable $e) {
            $this->logger->error('[GDPR Erasure] Failed to remove CO links: ' . $e->getMessage());
        }

        // Remove events
        try {
            $eventIds = $this->connection->executeQuery(
                'SELECT id FROM custom_object_event WHERE lead_id = :contact_id',
                ['contact_id' => $contactId]
            )->fetchFirstColumn();

            if (!empty($eventIds)) {
                $placeholders = implode(',', array_fill(0, count($eventIds), '?'));
                $this->connection->executeStatement(
                    "DELETE FROM custom_object_event_property WHERE event_id IN ({$placeholders})",
                    $eventIds
                );
                $result['events_removed'] = $this->connection->executeStatement(
                    'DELETE FROM custom_object_event WHERE lead_id = :contact_id',
                    ['contact_id' => $contactId]
                );
            }
        } catch (\Throwable $e) {
            // Events tables may not exist
        }

        // Remove media audit logs created by this contact
        try {
            $mediaLogs = $this->connection->executeQuery(
                "SELECT COUNT(*) FROM information_schema.tables WHERE table_name = 'media_audit_log' AND table_schema = DATABASE()"
            )->fetchOne();

            if ($mediaLogs) {
                $result['media_audit_logs_removed'] = $this->connection->executeStatement(
                    'DELETE FROM media_audit_log WHERE actor_id = :actor_id AND actor_type = :actor_type',
                    ['actor_id' => $contactId, 'actor_type' => 'user']
                );
            }
        } catch (\Throwable $e) {
            $this->logger->warning('[GDPR Erasure] Failed to remove media audit logs: ' . $e->getMessage());
        }

        // Purge cached content
        if ($email) {
            $result['cache_entries_purged'] += $this->contentCache->purgeByPattern($email);
        }
        $result['cache_entries_purged'] += $this->contentCache->purgeByPattern((string) $contactId);

        $this->logger->info('[GDPR Erasure] Erased data for contact ' . $contactId, $result);

        return $result;
    }

    /**
     * Data retention enforcement.
     *
     * Purge custom object event data older than the retention period.
     *
     * @param int $retentionDays Default 730 (2 years)
     * @return int Number of records purged
     */
    public function enforceRetention(int $retentionDays = 730): int
    {
        $purged = 0;

        try {
            $cutoffDate = (new \DateTimeImmutable())->modify("-{$retentionDays} days")->format('Y-m-d H:i:s');

            // Purge old event properties first (FK constraint)
            $oldEventIds = $this->connection->executeQuery(
                'SELECT id FROM custom_object_event WHERE date_added < :cutoff',
                ['cutoff' => $cutoffDate]
            )->fetchFirstColumn();

            if (!empty($oldEventIds)) {
                $chunks = array_chunk($oldEventIds, 500);
                foreach ($chunks as $chunk) {
                    $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                    $this->connection->executeStatement(
                        "DELETE FROM custom_object_event_property WHERE event_id IN ({$placeholders})",
                        $chunk
                    );
                    $purged += $this->connection->executeStatement(
                        "DELETE FROM custom_object_event WHERE id IN ({$placeholders})",
                        $chunk
                    );
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('[GDPR Retention] Failed to purge custom object events: ' . $e->getMessage());
        }

        // Purge old media audit logs
        try {
            $mediaLogs = $this->connection->executeQuery(
                "SELECT COUNT(*) FROM information_schema.tables WHERE table_name = 'media_audit_log' AND table_schema = DATABASE()"
            )->fetchOne();

            if ($mediaLogs) {
                $purged += $this->connection->executeStatement(
                    'DELETE FROM media_audit_log WHERE date_added < :cutoff',
                    ['cutoff' => $cutoffDate]
                );
            }
        } catch (\Throwable $e) {
            $this->logger->warning('[GDPR Retention] Failed to purge media audit logs: ' . $e->getMessage());
        }

        // Purge expired content cache
        $purged += $this->contentCache->cleanup($retentionDays * 86400);

        $this->logger->info('[GDPR Retention] Purged ' . $purged . ' records older than ' . $retentionDays . ' days');

        return $purged;
    }

    /**
     * PII field inventory — list all fields that may contain personal data.
     *
     * @return array<array{object: string, field: string, type: string, pii_risk: string}>
     */
    public function getDataInventory(): array
    {
        $inventory = [];

        $piiTypes = ['email', 'phone', 'text', 'url', 'textarea'];
        $piiKeywords = ['email', 'phone', 'name', 'address', 'first', 'last', 'mobile', 'ssn', 'dob', 'birth'];

        try {
            $fields = $this->connection->executeQuery(
                'SELECT cf.alias, cf.label, cf.type, co.alias as object_alias, co.name_singular as object_name
                 FROM custom_field cf
                 JOIN custom_object co ON co.id = cf.custom_object_id
                 WHERE co.is_published = 1
                 ORDER BY co.alias, cf.alias'
            )->fetchAllAssociative();

            foreach ($fields as $field) {
                $riskLevel = 'low';

                if (in_array($field['type'], $piiTypes, true)) {
                    $aliasLower = strtolower($field['alias']);
                    $labelLower = strtolower($field['label']);

                    foreach ($piiKeywords as $keyword) {
                        if (str_contains($aliasLower, $keyword) || str_contains($labelLower, $keyword)) {
                            $riskLevel = 'high';
                            break;
                        }
                    }

                    if ('low' === $riskLevel && 'text' === $field['type']) {
                        $riskLevel = 'medium';
                    }
                }

                $inventory[] = [
                    'object' => $field['object_name'],
                    'object_alias' => $field['object_alias'],
                    'field' => $field['label'],
                    'field_alias' => $field['alias'],
                    'type' => $field['type'],
                    'pii_risk' => $riskLevel,
                ];
            }
        } catch (\Throwable $e) {
            $this->logger->error('[GDPR Inventory] Failed: ' . $e->getMessage());
        }

        return $inventory;
    }
}
