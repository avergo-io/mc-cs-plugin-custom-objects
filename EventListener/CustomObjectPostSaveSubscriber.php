<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use MauticPlugin\CustomObjectsBundle\CustomObjectEvents;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Event\CustomObjectEvent;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Security\Permissions\CustomObjectPermissions;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class CustomObjectPostSaveSubscriber implements EventSubscriberInterface
{
    /**
     * @var CustomObjectModel
     */
    private $customObjectModel;

    /**
     * @var CustomObjectPermissions
     */
    private $permissions;

    public function __construct(
        CustomObjectModel $customObjectModel,
        CustomObjectPermissions $permissions
    ) {
        $this->customObjectModel = $customObjectModel;
        $this->permissions       = $permissions;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CustomObjectEvents::ON_CUSTOM_OBJECT_POST_SAVE => 'postSave',
        ];
    }

    /**
     * Persists the relationship object and invalidates permissions cache.
     */
    public function postSave(CustomObjectEvent $event): void
    {
        $object = $event->getCustomObject();

        if (CustomObject::TYPE_MASTER === $object->getType()) {
            // Invalidate permissions cache when object is saved/published
            $this->permissions->invalidateCache();
            return;
        }

        $object->getMasterObject()->setRelationshipObject($object);

        $this->customObjectModel->saveEntity($object->getMasterObject());

        // Invalidate permissions cache after all saves
        $this->permissions->invalidateCache();
    }
}
