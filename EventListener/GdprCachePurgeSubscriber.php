<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Mautic\LeadBundle\Event\LeadEvent;
use Mautic\LeadBundle\LeadEvents;
use MauticPlugin\CustomObjectsBundle\Service\ContentCache;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * GDPR compliance: purges cached content when a contact is deleted.
 *
 * When a contact is deleted (right to erasure, GDPR Art. 17), this subscriber
 * ensures that any cached content that may contain PII (connected content responses,
 * external content cached with contact-specific URLs) is purged.
 */
class GdprCachePurgeSubscriber implements EventSubscriberInterface
{
    private ContentCache $contentCache;
    private LoggerInterface $logger;

    public function __construct(ContentCache $contentCache, LoggerInterface $logger)
    {
        $this->contentCache = $contentCache;
        $this->logger = $logger;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LeadEvents::LEAD_POST_DELETE => ['onContactDelete', 0],
        ];
    }

    public function onContactDelete(LeadEvent $event): void
    {
        $contact = $event->getLead();
        $contactId = $contact->getId();
        $email = $contact->getEmail();

        if (null === $contactId) {
            return;
        }

        $purgedCount = 0;

        // Purge any cached content that may contain this contact's data
        // Connected content cache keys include the resolved URL which may contain the email
        if ($email) {
            $purgedCount += $this->contentCache->purgeByPattern($email);
        }

        // Purge by contact ID patterns
        $purgedCount += $this->contentCache->purgeByPattern((string) $contactId);

        if ($purgedCount > 0) {
            $this->logger->info(
                '[CustomObjects GDPR] Purged {count} cache entries for deleted contact {id}',
                ['count' => $purgedCount, 'id' => $contactId]
            );
        }
    }
}
