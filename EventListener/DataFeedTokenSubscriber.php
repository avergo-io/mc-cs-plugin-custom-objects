<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Event\EmailSendEvent;
use MauticPlugin\CustomObjectsBundle\Helper\TokenFormatter;
use MauticPlugin\CustomObjectsBundle\Model\DataFeedModel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class DataFeedTokenSubscriber implements EventSubscriberInterface
{
    private const TOKEN_REGEX = '/\{data-feed=([a-zA-Z0-9_-]+):([a-zA-Z0-9_,-]+)(?:\s*\|\s*([^}]*))?\}/';
    private const MAX_LIMIT = 50;

    private DataFeedModel $dataFeedModel;
    private TokenFormatter $tokenFormatter;

    public function __construct(DataFeedModel $dataFeedModel, TokenFormatter $tokenFormatter)
    {
        $this->dataFeedModel  = $dataFeedModel;
        $this->tokenFormatter = $tokenFormatter;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_SEND    => ['onEmailSend', -3],
            EmailEvents::EMAIL_ON_DISPLAY => ['onEmailSend', -3],
        ];
    }

    public function onEmailSend(EmailSendEvent $event): void
    {
        $content = $event->getContent();

        if (!str_contains($content, '{data-feed=')) {
            return;
        }

        $content = preg_replace_callback(self::TOKEN_REGEX, function ($matches) {
            $alias       = $matches[1];
            $fieldStr    = $matches[2];
            $optionsStr  = $matches[3] ?? '';

            $fields  = array_map('trim', explode(',', $fieldStr));
            $options = $this->parseOptions($optionsStr);

            return $this->resolveToken($alias, $fields, $options);
        }, $content) ?? $content;

        $event->setContent($content);
    }

    private function resolveToken(string $alias, array $fields, array $options): string
    {
        $feed = $this->dataFeedModel->fetchByAlias($alias);
        if (null === $feed) {
            return $options['default'] ?? '';
        }

        $limit  = min((int) ($options['limit'] ?? 10), self::MAX_LIMIT);
        $format = $options['format'] ?? 'default';

        // Parse where conditions if present
        $where = [];
        if (!empty($options['where'])) {
            $conditions = explode(',', $options['where']);
            foreach ($conditions as $cond) {
                $parts = explode(':', $cond, 3);
                if (3 === count($parts)) {
                    $where[] = ['field' => $parts[0], 'op' => $parts[1], 'value' => $parts[2]];
                }
            }
        }

        $items = $this->dataFeedModel->getItems($feed, $limit, $where);

        if (empty($items)) {
            return $options['default'] ?? '';
        }

        // Extract field values
        $fieldValues = [];
        $isMultiField = count($fields) > 1;
        $structuredData = [];

        foreach ($items as $item) {
            $itemValues = [];
            $structuredRow = [];
            foreach ($fields as $field) {
                $val = $item[$field] ?? '';
                $itemValues[] = htmlspecialchars((string) $val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $structuredRow[$field] = htmlspecialchars((string) $val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $structuredData[] = $structuredRow;

            if ($isMultiField) {
                $fieldValues[] = implode(' - ', $itemValues);
            } else {
                $fieldValues = array_merge($fieldValues, $itemValues);
            }
        }

        // Handle table format with structured data
        if ('table' === $format && !empty($structuredData)) {
            $labels = [];
            foreach ($fields as $f) {
                $labels[$f] = ucfirst(str_replace(['_', '-'], ' ', $f));
            }

            return $this->tokenFormatter->formatStructuredTable($structuredData, $labels);
        }

        return $this->tokenFormatter->format($fieldValues, $format);
    }

    private function parseOptions(string $optionsStr): array
    {
        $options = [];
        if ('' === trim($optionsStr)) {
            return $options;
        }

        $parts = array_map('trim', explode('|', $optionsStr));
        foreach ($parts as $part) {
            if (str_contains($part, '=')) {
                [$key, $value] = explode('=', $part, 2);
                $options[trim($key)] = trim($value);
            }
        }

        return $options;
    }
}
