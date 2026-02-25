<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Smoke;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\LeadBundle\Entity\Lead;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefContact;
use Symfony\Component\HttpFoundation\Response;

/**
 * Smoke Test: Custom Items CRUD Operations
 * 
 * Purpose: Verify critical path functionality for Custom Items (data records).
 * These tests ensure item creation, linking, unlinking, and deletion work correctly.
 * 
 * @group smoke
 * @group custom-items
 */
class CustomItemsCrudSmokeTest extends MauticMysqlTestCase
{
    private ?CustomObject $testObject = null;
    private ?CustomField $testField = null;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Create test custom object and field for all tests
        $this->testObject = $this->createTestCustomObject();
        $this->testField = $this->createTestField($this->testObject);
    }

    /**
     * @test
     * @testdox Custom Item can be created
     */
    public function customItemCanBeCreated(): void
    {
        $payload = [
            'name' => 'Test Item ' . uniqid(),
            'language' => 'en',
            'customFieldValues' => [
                $this->testField->getId() => 'Test Value',
            ],
        ];

        $this->client->request(
            'POST',
            sprintf('/s/custom/object/%d/item/save', $this->testObject->getId()),
            $payload
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_OK,
            $response->getStatusCode(),
            'Custom Item creation should return 200 OK'
        );
        
        $this->assertTrue(
            $response->isRedirect(),
            'Should redirect after successful creation'
        );
    }

    /**
     * @test
     * @testdox Custom Item appears in list after creation
     */
    public function customItemAppearsInList(): void
    {
        $customItem = $this->createTestCustomItem();
        
        $this->client->request(
            'GET',
            sprintf('/s/custom/object/%d/item/1', $this->testObject->getId())
        );
        
        $response = $this->client->getResponse();
        $content = $response->getContent();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $this->assertStringContainsString(
            $customItem->getName(),
            $content,
            'Created item should appear in list view'
        );
    }

    /**
     * @test
     * @testdox Custom Item can be viewed
     */
    public function customItemCanBeViewed(): void
    {
        $customItem = $this->createTestCustomItem();
        
        $this->client->request(
            'GET',
            sprintf(
                '/s/custom/object/%d/item/view/%d',
                $this->testObject->getId(),
                $customItem->getId()
            )
        );
        
        $response = $this->client->getResponse();
        $content = $response->getContent();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $this->assertStringContainsString(
            $customItem->getName(),
            $content,
            'Item details should be visible'
        );
    }

    /**
     * @test
     * @testdox Custom Item can be edited
     */
    public function customItemCanBeEdited(): void
    {
        $customItem = $this->createTestCustomItem();
        $newName = 'Updated Test Item';
        
        $payload = [
            'name' => $newName,
            'language' => 'en',
            'customFieldValues' => [
                $this->testField->getId() => 'Updated Value',
            ],
        ];
        
        $this->client->request(
            'POST',
            sprintf(
                '/s/custom/object/%d/item/save/%d',
                $this->testObject->getId(),
                $customItem->getId()
            ),
            $payload
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        
        // Verify changes persisted
        $this->em->clear();
        $updatedItem = $this->em->find(CustomItem::class, $customItem->getId());
        
        $this->assertEquals(
            $newName,
            $updatedItem->getName(),
            'Item name should be updated'
        );
    }

    /**
     * @test
     * @testdox Custom Item can be deleted
     */
    public function customItemCanBeDeleted(): void
    {
        $customItem = $this->createTestCustomItem();
        $itemId = $customItem->getId();
        
        $this->client->request(
            'POST',
            sprintf(
                '/s/custom/object/%d/item/delete/%d',
                $this->testObject->getId(),
                $itemId
            )
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_OK,
            $response->getStatusCode(),
            'Deletion should return 200 OK'
        );
        
        // Verify item is deleted
        $this->em->clear();
        $deletedItem = $this->em->find(CustomItem::class, $itemId);
        
        $this->assertNull(
            $deletedItem,
            'Item should be removed from database'
        );
    }

    /**
     * @test
     * @testdox Custom Item can be linked to Contact
     */
    public function customItemCanBeLinkedToContact(): void
    {
        $customItem = $this->createTestCustomItem();
        $contact = $this->createTestContact();
        
        $this->client->request(
            'POST',
            sprintf(
                '/s/custom/item/%d/link/contact/%d.json',
                $customItem->getId(),
                $contact->getId()
            )
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_OK,
            $response->getStatusCode(),
            'Linking should succeed'
        );
        
        // Verify link exists
        $this->em->clear();
        $linkRepository = $this->em->getRepository(CustomItemXrefContact::class);
        $link = $linkRepository->findOneBy([
            'customItem' => $customItem->getId(),
            'contact' => $contact->getId(),
        ]);
        
        $this->assertNotNull(
            $link,
            'Link between item and contact should exist'
        );
    }

    /**
     * @test
     * @testdox Custom Item can be unlinked from Contact
     */
    public function customItemCanBeUnlinkedFromContact(): void
    {
        $customItem = $this->createTestCustomItem();
        $contact = $this->createTestContact();
        
        // Create link
        $link = new CustomItemXrefContact($customItem, $contact);
        $this->em->persist($link);
        $this->em->flush();
        $linkId = $link->getId();
        
        // Unlink
        $this->client->request(
            'POST',
            sprintf(
                '/s/custom/item/%d/unlink/contact/%d.json',
                $customItem->getId(),
                $contact->getId()
            )
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_OK,
            $response->getStatusCode(),
            'Unlinking should succeed'
        );
        
        // Verify link is removed
        $this->em->clear();
        $deletedLink = $this->em->find(CustomItemXrefContact::class, $linkId);
        
        $this->assertNull(
            $deletedLink,
            'Link should be removed'
        );
    }

    /**
     * @test
     * @testdox Batch delete removes multiple items
     */
    public function batchDeleteRemovesMultipleItems(): void
    {
        $item1 = $this->createTestCustomItem();
        $item2 = $this->createTestCustomItem();
        $item3 = $this->createTestCustomItem();
        
        $ids = [$item1->getId(), $item2->getId(), $item3->getId()];
        
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/%d/item/batch/delete', $this->testObject->getId()),
            ['ids' => $ids]
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        
        // Verify all items deleted
        $this->em->clear();
        foreach ($ids as $id) {
            $item = $this->em->find(CustomItem::class, $id);
            $this->assertNull($item, "Item {$id} should be deleted");
        }
    }

    /**
     * Helper: Create test Custom Object
     */
    private function createTestCustomObject(): CustomObject
    {
        $customObject = new CustomObject();
        $customObject->setAlias('smoke_items_' . uniqid());
        $customObject->setNameSingular('Smoke Item Test');
        $customObject->setNamePlural('Smoke Item Tests');
        $customObject->setDescription('For smoke testing items');
        $customObject->setLanguage('en');
        
        $this->em->persist($customObject);
        $this->em->flush();
        
        return $customObject;
    }

    /**
     * Helper: Create test Custom Field
     */
    private function createTestField(CustomObject $customObject): CustomField
    {
        $field = new CustomField();
        $field->setCustomObject($customObject);
        $field->setLabel('Test Field');
        $field->setAlias('test_field_' . uniqid());
        $field->setType('text');
        $field->setRequired(false);
        $field->setOrder(1);
        
        $this->em->persist($field);
        $this->em->flush();
        
        return $field;
    }

    /**
     * Helper: Create test Custom Item
     */
    private function createTestCustomItem(): CustomItem
    {
        $customItem = new CustomItem($this->testObject);
        $customItem->setName('Smoke Test Item ' . uniqid());
        $customItem->setLanguage('en');
        
        $this->em->persist($customItem);
        $this->em->flush();
        
        return $customItem;
    }

    /**
     * Helper: Create test Contact
     */
    private function createTestContact(): Lead
    {
        $contact = new Lead();
        $contact->setFirstname('Test');
        $contact->setLastname('Contact');
        $contact->setEmail('test' . uniqid() . '@example.com');
        
        $this->em->persist($contact);
        $this->em->flush();
        
        return $contact;
    }
}
