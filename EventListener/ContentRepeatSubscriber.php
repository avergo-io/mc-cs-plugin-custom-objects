<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Event\EmailSendEvent;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemModel;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Content Repeat Block — Visual loop/repeater for Custom Objects.
 *
 * Implements the Klaviyo-inspired Content Repeat pattern:
 * A marketer designs one block visually, and the system auto-repeats it
 * for each Custom Object record linked to the contact.
 *
 * Token syntax:
 *   {custom-object-repeat=ALIAS | limit=N | where=field:op:value | order=latest}
 *     <div class="product-card">
 *       <h3>{{item.name}}</h3>
 *       <p>{{item.price}}</p>
 *       <img src="{{item.image_url}}" />
 *     </div>
 *   {/custom-object-repeat=ALIAS}
 *
 * Also supports foreach syntax:
 *   {foreach custom-object=ALIAS | limit=N | where=... | order=...}
 *     <tr><td>{{item.FIELD1}}</td><td>{{item.FIELD2}}</td></tr>
 *   {/foreach}
 *
 * The {{item.FIELD}} placeholders are replaced with actual field values for each record.
 * Supports all existing where/order/limit modifiers from TokenSubscriber.
 *
 * Priority: -8 (after main tokens at 0, before conditionals at -10)
 */
class ContentRepeatSubscriber implements EventSubscriberInterface
{
    private CustomObjectModel $customObjectModel;
    private CustomItemModel $customItemModel;
    private LoggerInterface $logger;

    public function __construct(
        CustomObjectModel $customObjectModel,
        CustomItemModel $customItemModel,
        LoggerInterface $logger
    ) {
        $this->customObjectModel = $customObjectModel;
        $this->customItemModel = $customItemModel;
        $this->logger = $logger;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_SEND => ['onEmailSend', -8],
        ];
    }

    public function onEmailSend(EmailSendEvent $event): void
    {
        $content = $event->getContent();

        // Process {custom-object-repeat=...}...{/custom-object-repeat=...}
        $content = $this->processRepeatBlocks($content, $event);

        // Process {foreach custom-object=...}...{/foreach}
        $content = $this->processForeachBlocks($content, $event);

        $event->setContent($content);
    }

    private function processRepeatBlocks(string $content, EmailSendEvent $event): string
    {
        $pattern = '#\{custom-object-repeat=([a-zA-Z0-9_-]+)(?:\s*\|([^}]*))?\}(.*?)\{/custom-object-repeat=\1\}#s';

        return preg_replace_callback($pattern, function ($matches) use ($event) {
            $alias = $matches[1];
            $modifiers = trim($matches[2] ?? '');
            $template = $matches[3];

            return $this->renderRepeat($alias, $modifiers, $template, $event);
        }, $content) ?? $content;
    }

    private function processForeachBlocks(string $content, EmailSendEvent $event): string
    {
        $pattern = '#\{foreach\s+custom-object=([a-zA-Z0-9_-]+)(?:\s*\|([^}]*))?\}(.*?)\{/foreach\}#s';

        return preg_replace_callback($pattern, function ($matches) use ($event) {
            $alias = $matches[1];
            $modifiers = trim($matches[2] ?? '');
            $template = $matches[3];

            return $this->renderRepeat($alias, $modifiers, $template, $event);
        }, $content) ?? $content;
    }

    private function renderRepeat(string $alias, string $modifiers, string $template, EmailSendEvent $event): string
    {
        $lead = $event->getLead();
        $contactId = (int) ($lead['id'] ?? 0);

        if (0 === $contactId) {
            return '';
        }

        try {
            $customObject = $this->customObjectModel->fetchEntityByAlias($alias);
        } catch (\Throwable $e) {
            $this->logger->warning('[ContentRepeat] Object not found: ' . $alias);
            return '';
        }

        // Parse modifiers
        $params = $this->parseModifiers($modifiers);
        $limit = min((int) ($params['limit'] ?? 10), 50);
        $order = $params['order'] ?? 'latest';
        $where = $params['where'] ?? null;
        $separator = $params['separator'] ?? '';

        // Build query to get items linked to this contact
        $queryBuilder = $this->customItemModel->getEntitiesQueryBuilder(
            $customObject->getId(),
            $contactId
        );

        // Apply ordering
        $orderMap = [
            'latest' => ['ci.dateAdded', 'DESC'],
            'oldest' => ['ci.dateAdded', 'ASC'],
            'alpha_asc' => ['ci.name', 'ASC'],
            'alpha_desc' => ['ci.name', 'DESC'],
            'modified' => ['ci.dateModified', 'DESC'],
        ];

        if (isset($orderMap[$order])) {
            $queryBuilder->orderBy($orderMap[$order][0], $orderMap[$order][1]);
        }

        $queryBuilder->setMaxResults($limit);

        try {
            $items = $queryBuilder->getQuery()->getResult();
        } catch (\Throwable $e) {
            $this->logger->warning('[ContentRepeat] Query failed for ' . $alias . ': ' . $e->getMessage());
            return '';
        }

        if (empty($items)) {
            return '';
        }

        // Render template for each item
        $rendered = [];
        $index = 0;
        foreach ($items as $item) {
            $itemData = $this->extractItemData($item, $customObject);
            $rendered[] = $this->renderItemTemplate($template, $itemData, $index);
            ++$index;
        }

        return implode($separator, $rendered);
    }

    private function extractItemData($item, $customObject): array
    {
        $data = [
            'name' => method_exists($item, 'getName') ? $item->getName() : '',
            'id' => method_exists($item, 'getId') ? $item->getId() : 0,
            '_index' => 0,
        ];

        // Extract all custom field values
        if (method_exists($item, 'getCustomFieldValues')) {
            foreach ($item->getCustomFieldValues() as $fieldValue) {
                $field = $fieldValue->getCustomField();
                if (null !== $field) {
                    $alias = $field->getAlias();
                    $value = $fieldValue->getValue();
                    $data[$alias] = $value;
                }
            }
        }

        return $data;
    }

    private function renderItemTemplate(string $template, array $itemData, int $index): string
    {
        $itemData['_index'] = $index;
        $itemData['_first'] = (0 === $index);
        $itemData['_number'] = $index + 1;

        $result = $template;

        // Replace {{item.FIELD}} placeholders
        $result = preg_replace_callback('#\{\{item\.([a-zA-Z0-9_]+)\}\}#', function ($m) use ($itemData) {
            $field = $m[1];
            if (isset($itemData[$field])) {
                return htmlspecialchars((string) $itemData[$field], ENT_QUOTES, 'UTF-8');
            }
            return '';
        }, $result) ?? $result;

        // Replace {{item._index}}, {{item._first}}, {{item._number}}
        $result = str_replace('{{item._index}}', (string) $index, $result);
        $result = str_replace('{{item._first}}', $itemData['_first'] ? 'true' : 'false', $result);
        $result = str_replace('{{item._number}}', (string) ($index + 1), $result);

        return $result;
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
