<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Doctrine\DBAL\Connection;
use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Event\EmailSendEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event tokens with aggregation functions.
 *
 * Token syntax:
 *   {custom-event=EVENT_NAME:FIELD1,FIELD2 | aggregate=count | timeframe=last_30_days | limit=5}
 *
 * Aggregate functions: count, sum, avg, min, max
 * Timeframes: last_7_days, last_30_days, last_90_days, last_365_days, all_time
 *
 * Priority: -6 (after main CO tokens, before external content)
 */
class EventTokenSubscriber implements EventSubscriberInterface
{
    private Connection $connection;
    private LoggerInterface $logger;

    public function __construct(Connection $connection, LoggerInterface $logger)
    {
        $this->connection = $connection;
        $this->logger = $logger;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_SEND => ['onEmailSend', -6],
        ];
    }

    public function onEmailSend(EmailSendEvent $event): void
    {
        $content = $event->getContent();
        if (!str_contains($content, '{custom-event=')) {
            return;
        }

        $lead = $event->getLead();
        $contactId = (int) ($lead['id'] ?? 0);
        if (0 === $contactId) {
            return;
        }

        $pattern = '#\{custom-event=([a-zA-Z0-9_-]+):([a-zA-Z0-9_,-]+)(?:\s*\|([^}]*))?\}#';

        $content = preg_replace_callback($pattern, function ($matches) use ($contactId) {
            $eventName = $matches[1];
            $fieldStr = $matches[2];
            $modifiers = $matches[3] ?? '';

            return $this->resolveEventToken($eventName, $fieldStr, $modifiers, $contactId);
        }, $content) ?? $content;

        $event->setContent($content);
    }

    private function resolveEventToken(string $eventName, string $fieldStr, string $modifiers, int $contactId): string
    {
        $params = $this->parseModifiers($modifiers);
        $aggregate = $params['aggregate'] ?? null;
        $timeframe = $params['timeframe'] ?? 'all_time';
        $limit = min((int) ($params['limit'] ?? 10), 50);
        $format = $params['format'] ?? 'default';
        $default = $params['default'] ?? '';

        $fields = array_map('trim', explode(',', $fieldStr));

        try {
            // Check if the custom_object_event table exists (from CustomObjectsEventsBundle)
            $tableExists = $this->connection->executeQuery(
                "SELECT COUNT(*) FROM information_schema.tables WHERE table_name = 'custom_object_event' AND table_schema = DATABASE()"
            )->fetchOne();

            if (!$tableExists) {
                return $default;
            }

            if (null !== $aggregate) {
                return $this->resolveAggregate($eventName, $fields, $aggregate, $timeframe, $contactId, $default);
            }

            return $this->resolveEventList($eventName, $fields, $timeframe, $limit, $format, $contactId, $default);
        } catch (\Throwable $e) {
            $this->logger->warning('[EventToken] Failed: ' . $e->getMessage());
            return $default;
        }
    }

    private function resolveAggregate(string $eventName, array $fields, string $aggregate, string $timeframe, int $contactId, string $default): string
    {
        $validAggregates = ['count', 'sum', 'avg', 'min', 'max'];
        if (!in_array($aggregate, $validAggregates, true)) {
            return $default;
        }

        $timeCondition = $this->buildTimeCondition($timeframe);

        if ('count' === $aggregate) {
            $sql = 'SELECT COUNT(*) FROM custom_object_event WHERE name = :event_name AND lead_id = :contact_id';
            if ($timeCondition) {
                $sql .= ' AND ' . $timeCondition;
            }

            $result = $this->connection->executeQuery($sql, [
                'event_name' => $eventName,
                'contact_id' => $contactId,
            ])->fetchOne();

            return (string) ($result ?? 0);
        }

        // For sum/avg/min/max, we need to aggregate on event property values
        $field = $fields[0] ?? 'value';
        $sql = "SELECT {$aggregate}(CAST(ep.value AS DECIMAL(10,2)))
                FROM custom_object_event e
                JOIN custom_object_event_property ep ON ep.event_id = e.id
                WHERE e.name = :event_name AND e.lead_id = :contact_id AND ep.name = :field_name";

        if ($timeCondition) {
            $sql .= ' AND ' . str_replace('date_added', 'e.date_added', $timeCondition);
        }

        $result = $this->connection->executeQuery($sql, [
            'event_name' => $eventName,
            'contact_id' => $contactId,
            'field_name' => $field,
        ])->fetchOne();

        if (null === $result || false === $result) {
            return $default;
        }

        return (string) round((float) $result, 2);
    }

    private function resolveEventList(string $eventName, array $fields, string $timeframe, int $limit, string $format, int $contactId, string $default): string
    {
        $timeCondition = $this->buildTimeCondition($timeframe);

        $sql = 'SELECT e.id, e.date_added FROM custom_object_event e WHERE e.name = :event_name AND e.lead_id = :contact_id';
        if ($timeCondition) {
            $sql .= ' AND ' . str_replace('date_added', 'e.date_added', $timeCondition);
        }
        $sql .= ' ORDER BY e.date_added DESC LIMIT ' . $limit;

        $events = $this->connection->executeQuery($sql, [
            'event_name' => $eventName,
            'contact_id' => $contactId,
        ])->fetchAllAssociative();

        if (empty($events)) {
            return $default;
        }

        $items = [];
        foreach ($events as $eventRow) {
            $eventId = $eventRow['id'];
            $item = ['date' => $eventRow['date_added']];

            // Fetch properties for each event
            $props = $this->connection->executeQuery(
                'SELECT name, value FROM custom_object_event_property WHERE event_id = :event_id',
                ['event_id' => $eventId]
            )->fetchAllAssociative();

            foreach ($props as $prop) {
                $item[$prop['name']] = $prop['value'];
            }

            // Extract requested fields
            $fieldValues = [];
            foreach ($fields as $field) {
                $fieldValues[] = htmlspecialchars((string) ($item[$field] ?? ''), ENT_QUOTES, 'UTF-8');
            }

            $items[] = implode(', ', $fieldValues);
        }

        // Apply format
        switch ($format) {
            case 'or-list':
                return implode(' or ', $items);
            case 'and-list':
                return implode(' and ', $items);
            case 'bullet-list':
                return '<ul>' . implode('', array_map(fn ($i) => '<li>' . $i . '</li>', $items)) . '</ul>';
            case 'ordered-list':
                return '<ol>' . implode('', array_map(fn ($i) => '<li>' . $i . '</li>', $items)) . '</ol>';
            default:
                return implode(', ', $items);
        }
    }

    private function buildTimeCondition(string $timeframe): string
    {
        switch ($timeframe) {
            case 'last_7_days':
                return "date_added >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case 'last_30_days':
                return "date_added >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            case 'last_90_days':
                return "date_added >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
            case 'last_365_days':
                return "date_added >= DATE_SUB(NOW(), INTERVAL 365 DAY)";
            case 'all_time':
            default:
                return '';
        }
    }

    private function parseModifiers(string $modifiers): array
    {
        $params = [];
        if (empty($modifiers)) {
            return $params;
        }

        $parts = array_map('trim', explode('|', $modifiers));
        foreach ($parts as $part) {
            if (str_contains($part, '=')) {
                [$key, $value] = explode('=', $part, 2);
                $params[trim($key)] = trim($value);
            }
        }

        return $params;
    }
}
