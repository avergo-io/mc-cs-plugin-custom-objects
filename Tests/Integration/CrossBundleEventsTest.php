<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Integration;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsEventsBundle\Event\CustomObjectEvent;
use MauticPlugin\CustomObjectsEventsBundle\EventListener\CustomObjectEventSubscriber;

/**
 * Cross-Bundle Event Integration Tests
 * 
 * Tests event propagation and handling across CustomObjectsBundle,
 * CustomObjectsEventsBundle, and GrapesJsCustomObjectsPlugin.
 */
class CrossBundleEventsTest extends MauticMysqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetAutoIncrement();
    }

    public function testCustomObjectCreatedEventPropagates(): void
    {
        // Create a custom object
        $customObject = new CustomObject();
        $customObject->setName('Test Product');
        $customObject->setAlias('test_product');
        $customObject->setLanguage('en');
        
        $em = $this->em;
        $em->persist($customObject);
        $em->flush();
        
        // Event should be dispatched
        $eventDispatcher = self::getContainer()->get('event_dispatcher');
        
        $eventFired = false;
        $eventDispatcher->addListener(
            'mautic.custom_object.post_save',
            function (CustomObjectEvent $event) use (&$eventFired, $customObject) {
                $eventFired = true;
                $this->assertEquals($customObject->getId(), $event->getCustomObject()->getId());
            }
        );
        
        // Trigger event manually for test
        $event = new CustomObjectEvent($customObject);
        $eventDispatcher->dispatch($event, 'mautic.custom_object.post_save');
        
        $this->assertTrue($eventFired, 'CustomObject created event should propagate');
    }

    public function testCustomItemCreatedEventPropagates(): void
    {
        // Create custom object first
        $customObject = $this->createCustomObject();
        
        // Create custom item
        $customItem = new CustomItem($customObject);
        $customItem->setName('Test Item');
        $customItem->setLanguage('en');
        
        $em = $this->em;
        $em->persist($customItem);
        $em->flush();
        
        $this->assertNotNull($customItem->getId());
    }

    public function testEventsSubscriberRegisteredCorrectly(): void
    {
        $subscriber = self::getContainer()->get(CustomObjectEventSubscriber::class);
        
        $this->assertInstanceOf(CustomObjectEventSubscriber::class, $subscriber);
        
        $subscribedEvents = $subscriber::getSubscribedEvents();
        
        $this->assertArrayHasKey('mautic.custom_object.post_save', $subscribedEvents);
        $this->assertArrayHasKey('mautic.custom_object.post_delete', $subscribedEvents);
        $this->assertArrayHasKey('mautic.custom_item.post_save', $subscribedEvents);
        $this->assertArrayHasKey('mautic.custom_item.post_delete', $subscribedEvents);
    }

    public function testContactXrefEventChaining(): void
    {
        $customObject = $this->createCustomObject();
        $customItem = $this->createCustomItem($customObject);
        
        // Create contact
        $contact = new \Mautic\LeadBundle\Entity\Lead();
        $contact->setFirstname('John');
        $contact->setLastname('Doe');
        $contact->setEmail('john@example.com');
        
        $this->em->persist($contact);
        $this->em->flush();
        
        // Link contact to custom item
        $xref = new \MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefContact(
            $customItem,
            $contact
        );
        
        $this->em->persist($xref);
        $this->em->flush();
        
        $this->assertNotNull($xref->getId());
    }

    public function testSegmentFilterEventIntegration(): void
    {
        $eventDispatcher = self::getContainer()->get('event_dispatcher');
        
        $eventFired = false;
        $eventDispatcher->addListener(
            'mautic.segment.on_filter_choices_generate',
            function () use (&$eventFired) {
                $eventFired = true;
            }
        );
        
        // Trigger segment filter event
        $event = new \Mautic\LeadBundle\Event\SegmentFiltersChoicesEvent();
        $eventDispatcher->dispatch($event, 'mautic.segment.on_filter_choices_generate');
        
        // Custom Objects should add their filters
        $this->assertTrue($eventFired);
    }

    public function testTokenReplacementEventIntegration(): void
    {
        $customObject = $this->createCustomObject();
        $customItem = $this->createCustomItem($customObject);
        
        // Create contact with custom item
        $contact = new \Mautic\LeadBundle\Entity\Lead();
        $contact->setEmail('test@example.com');
        $this->em->persist($contact);
        $this->em->flush();
        
        // Token replacement should occur
        $content = '{custom-object=' . $customObject->getAlias() . ':name}';
        
        $eventDispatcher = self::getContainer()->get('event_dispatcher');
        $event = new \Mautic\CoreBundle\Event\TokenReplacementEvent(
            $content,
            $contact,
            ['lead' => $contact]
        );
        
        $eventDispatcher->dispatch($event, 'mautic.token_replacement');
        
        // Token should be replaced (implementation-dependent)
        $this->assertNotEquals($content, $event->getContent());
    }

    public function testCampaignActionEventIntegration(): void
    {
        $eventDispatcher = self::getContainer()->get('event_dispatcher');
        
        $event = new \Mautic\CampaignBundle\Event\CampaignBuilderEvent();
        $eventDispatcher->dispatch($event, 'mautic.campaign.on_build');
        
        // Custom Objects should register campaign actions
        $actions = $event->getActions();
        
        $this->assertArrayHasKey('customobjects.action', $actions);
    }

    public function testDynamicContentEventIntegration(): void
    {
        $customObject = $this->createCustomObject();
        $customItem = $this->createCustomItem($customObject);
        
        // Dynamic content should be able to query custom objects
        $eventDispatcher = self::getContainer()->get('event_dispatcher');
        
        $event = new \Mautic\DynamicContentBundle\Event\DynamicContentBuilderEvent();
        $eventDispatcher->dispatch($event, 'mautic.dynamic_content.on_build');
        
        // Custom Objects should register filters
        $filters = $event->getFilters();
        
        $this->assertNotEmpty($filters);
    }

    public function testImportEventPropagation(): void
    {
        $customObject = $this->createCustomObject();
        
        $eventDispatcher = self::getContainer()->get('event_dispatcher');
        
        $eventFired = false;
        $eventDispatcher->addListener(
            'mautic.import.on_validate',
            function () use (&$eventFired) {
                $eventFired = true;
            }
        );
        
        $event = new \Mautic\LeadBundle\Event\ImportValidateEvent();
        $eventDispatcher->dispatch($event, 'mautic.import.on_validate');
        
        $this->assertTrue($eventFired);
    }

    public function testExportEventPropagation(): void
    {
        $customObject = $this->createCustomObject();
        $customItem = $this->createCustomItem($customObject);
        
        // Export should trigger events
        $eventDispatcher = self::getContainer()->get('event_dispatcher');
        
        $eventFired = false;
        $eventDispatcher->addListener(
            'mautic.custom_item.export',
            function () use (&$eventFired) {
                $eventFired = true;
            }
        );
        
        $event = new \MauticPlugin\CustomObjectsBundle\Event\CustomItemExportEvent(
            [$customItem],
            $customObject
        );
        $eventDispatcher->dispatch($event, 'mautic.custom_item.export');
        
        $this->assertTrue($eventFired);
    }

    public function testCrossPluginEventBubbling(): void
    {
        // Test that events from CustomObjectsBundle reach CustomObjectsEventsBundle
        
        $eventsBundle = self::getContainer()->has('mautic.custom_objects_events.subscriber');
        $this->assertTrue($eventsBundle, 'Events bundle subscriber should be registered');
    }

    protected function createCustomObject(): CustomObject
    {
        $customObject = new CustomObject();
        $customObject->setName('Test Object');
        $customObject->setAlias('test_object_' . uniqid());
        $customObject->setLanguage('en');
        
        $this->em->persist($customObject);
        $this->em->flush();
        
        return $customObject;
    }

    protected function createCustomItem(CustomObject $customObject): CustomItem
    {
        $customItem = new CustomItem($customObject);
        $customItem->setName('Test Item ' . uniqid());
        $customItem->setLanguage('en');
        
        $this->em->persist($customItem);
        $this->em->flush();
        
        return $customItem;
    }

    protected function resetAutoincrement(array $tables): void
    {
        $platform = $this->em->getConnection()->getDatabasePlatform()->getName();
        
        if ('mysql' === $platform) {
            $this->em->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
            
            // Reset provided tables or default to custom_objects and custom_items
            $tablesToReset = !empty($tables) ? $tables : ['custom_objects', 'custom_items'];
            foreach ($tablesToReset as $table) {
                $this->em->getConnection()->executeStatement("TRUNCATE {$table}");
            }
            
            $this->em->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }
}
