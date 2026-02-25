<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Mautic\CoreBundle\CoreEvents;
use Mautic\LeadBundle\Event\LeadEvent;
use Mautic\LeadBundle\LeadEvents;
use MauticPlugin\CustomObjectsBundle\CustomObjectEvents;
use MauticPlugin\CustomObjectsBundle\Event\CustomItemEvent;
use MauticPlugin\CustomObjectsBundle\Event\CustomObjectEvent;
use MauticPlugin\CustomObjectsBundle\Service\CacheManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Subscriber for invalidating cache on entity changes.
 */
class CacheInvalidationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private CacheManagerInterface $cacheManager
    ) {
    }

    /**
     * {@inheritdoc}
     *
     * @return array<string, string|array<int, string|int>>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            // Custom Object events
            CustomObjectEvents::ON_CUSTOM_OBJECT_POST_SAVE   => ['onCustomObjectPostSave', 0],
            CustomObjectEvents::ON_CUSTOM_OBJECT_POST_DELETE => ['onCustomObjectPostDelete', 0],

            // Contact events - invalidate contact-related cache
            LeadEvents::LEAD_POST_SAVE   => ['onContactPostSave', 0],
            LeadEvents::LEAD_POST_DELETE => ['onContactPostDelete', 0],

            // Custom Item events would go here when events are defined
            // CustomObjectEvents::CUSTOM_ITEM_POST_SAVE => ['onCustomItemPostSave', 0],
        ];
    }

    /**
     * Handle custom object post-save event.
     *
     * @param CustomObjectEvent $event Event
     */
    public function onCustomObjectPostSave($event): void
    {
        if (!$event instanceof CustomObjectEvent) {
            return;
        }

        $customObject = $event->getCustomObject();
        if (null === $customObject || null === $customObject->getId()) {
            return;
        }

        $this->cacheManager->invalidateForCustomObject($customObject->getId());
    }

    /**
     * Handle custom object post-delete event.
     *
     * @param CustomObjectEvent $event Event
     */
    public function onCustomObjectPostDelete($event): void
    {
        if (!$event instanceof CustomObjectEvent) {
            return;
        }

        $customObject = $event->getCustomObject();
        if (null === $customObject || null === $customObject->getId()) {
            return;
        }

        $this->cacheManager->invalidateForCustomObject($customObject->getId());
    }

    /**
     * Handle contact post-save event.
     *
     * @param LeadEvent $event Event
     */
    public function onContactPostSave(LeadEvent $event): void
    {
        $contact = $event->getLead();
        if (null === $contact || null === $contact->getId()) {
            return;
        }

        $this->cacheManager->invalidateForContact($contact->getId());
    }

    /**
     * Handle contact post-delete event.
     *
     * @param LeadEvent $event Event
     */
    public function onContactPostDelete(LeadEvent $event): void
    {
        $contact = $event->getLead();
        if (null === $contact || null === $contact->getId()) {
            return;
        }

        $this->cacheManager->invalidateForContact($contact->getId());
    }

    /**
     * Handle custom item post-save event.
     *
     * @param CustomItemEvent $event Event
     */
    public function onCustomItemPostSave(CustomItemEvent $event): void
    {
        $customItem = $event->getCustomItem();
        if (null === $customItem || null === $customItem->getCustomObject()) {
            return;
        }

        $objectId = $customItem->getCustomObject()->getId();
        if (null !== $objectId) {
            $this->cacheManager->invalidateForCustomObject($objectId);
        }

        // Also invalidate contact cache if item is linked to contacts
        foreach ($customItem->getContactReferences() as $reference) {
            if (null !== $reference->getContact() && null !== $reference->getContact()->getId()) {
                $this->cacheManager->invalidateForContact($reference->getContact()->getId());
            }
        }
    }
}
