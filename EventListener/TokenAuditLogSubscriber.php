<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Event\EmailSendEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Audit logging for token rendering events.
 *
 * Logs which tokens were rendered for which contacts, supporting:
 * - GDPR compliance (data access audit trail)
 * - Debugging (what data was included in emails)
 * - Performance monitoring (token render timing)
 *
 * Runs at lowest priority to capture the final state after all token processing.
 */
class TokenAuditLogSubscriber implements EventSubscriberInterface
{
    private LoggerInterface $logger;
    private bool $enabled;

    public function __construct(LoggerInterface $logger, bool $enabled = true)
    {
        $this->logger = $logger;
        $this->enabled = $enabled;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_SEND => ['onEmailSend', -100],
        ];
    }

    public function onEmailSend(EmailSendEvent $event): void
    {
        if (!$this->enabled) {
            return;
        }

        $lead = $event->getLead();
        $contactId = $lead['id'] ?? 'unknown';
        $email = $event->getEmail();
        $emailId = $email ? $email->getId() : 'unknown';
        $emailSubject = $email ? $email->getSubject() : 'unknown';
        $tokens = $event->getTokens();

        // Extract custom object tokens that were resolved
        $coTokens = [];
        $externalTokens = [];
        $connectedTokens = [];
        $dataFeedTokens = [];

        foreach (array_keys($tokens) as $tokenKey) {
            if (str_contains($tokenKey, '{custom-object=')) {
                $coTokens[] = $tokenKey;
            } elseif (str_contains($tokenKey, '{external-content')) {
                $externalTokens[] = $tokenKey;
            } elseif (str_contains($tokenKey, '{connected-content')) {
                $connectedTokens[] = $tokenKey;
            } elseif (str_contains($tokenKey, '{data-feed=')) {
                $dataFeedTokens[] = $tokenKey;
            }
        }

        // Only log if custom object-related tokens were processed
        $totalCOTokens = count($coTokens) + count($externalTokens) + count($connectedTokens) + count($dataFeedTokens);
        if (0 === $totalCOTokens) {
            return;
        }

        $content = $event->getContent();

        // Check for unresolved tokens (indicates rendering failure)
        $unresolvedPatterns = [
            '{custom-object=',
            '{custom-object-if=',
            '{external-content',
            '{connected-content',
            '{data-feed=',
        ];
        $unresolvedCount = 0;
        foreach ($unresolvedPatterns as $pattern) {
            $unresolvedCount += substr_count($content, $pattern);
        }

        $auditEntry = [
            'event' => 'token_render',
            'contact_id' => $contactId,
            'email_id' => $emailId,
            'email_subject' => $emailSubject,
            'tokens' => [
                'custom_object' => count($coTokens),
                'external_content' => count($externalTokens),
                'connected_content' => count($connectedTokens),
                'data_feed' => count($dataFeedTokens),
                'total' => $totalCOTokens,
            ],
            'unresolved_count' => $unresolvedCount,
            'source' => $event->getSource(),
            'timestamp' => (new \DateTimeImmutable())->format('c'),
        ];

        if ($unresolvedCount > 0) {
            $this->logger->warning('[CustomObjects Audit] Token rendering incomplete', $auditEntry);
        } else {
            $this->logger->info('[CustomObjects Audit] Tokens rendered successfully', $auditEntry);
        }
    }
}
