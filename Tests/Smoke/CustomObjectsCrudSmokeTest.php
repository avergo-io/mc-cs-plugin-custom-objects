<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Smoke;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use Symfony\Component\HttpFoundation\Response;

/**
 * Smoke Test: Custom Objects CRUD Operations
 * 
 * Purpose: Verify critical path functionality for Custom Objects.
 * These tests ensure basic create, read, update, delete operations work end-to-end.
 * 
 * Failure in any of these tests indicates a critical system malfunction.
 * 
 * @group smoke
 * @group custom-objects
 */
class CustomObjectsCrudSmokeTest extends MauticMysqlTestCase
{
    /**
     * @test
     * @testdox Custom Object can be created successfully
     */
    public function customObjectCanBeCreated(): void
    {
        $payload = [
            'alias' => 'test_object_' . uniqid(),
            'nameSingular' => 'Test Object',
            'namePlural' => 'Test Objects',
            'description' => 'Smoke test object',
            'language' => 'en',
        ];

        $this->client->request('POST', '/s/custom/object/save', $payload);
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_OK,
            $response->getStatusCode(),
            'Custom Object creation should return 200 OK'
        );
        
        // Verify redirect to list or view page
        $this->assertTrue(
            $response->isRedirect(),
            'Should redirect after successful creation'
        );
    }

    /**
     * @test
     * @testdox Custom Object appears in list after creation
     */
    public function customObjectAppearsInList(): void
    {
        // Create object
        $customObject = $this->createTestCustomObject();
        
        // Navigate to list
        $this->client->request('GET', '/s/custom/object');
        
        $response = $this->client->getResponse();
        $content = $response->getContent();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $this->assertStringContainsString(
            $customObject->getNameSingular(),
            $content,
            'Created object should appear in list view'
        );
    }

    /**
     * @test
     * @testdox Custom Object can be viewed
     */
    public function customObjectCanBeViewed(): void
    {
        $customObject = $this->createTestCustomObject();
        
        $this->client->request('GET', sprintf('/s/custom/object/view/%d', $customObject->getId()));
        
        $response = $this->client->getResponse();
        $content = $response->getContent();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        $this->assertStringContainsString(
            $customObject->getNameSingular(),
            $content,
            'Object details should be visible'
        );
    }

    /**
     * @test
     * @testdox Custom Object can be edited
     */
    public function customObjectCanBeEdited(): void
    {
        $customObject = $this->createTestCustomObject();
        $newName = 'Updated Test Object';
        
        $payload = [
            'alias' => $customObject->getAlias(),
            'nameSingular' => $newName,
            'namePlural' => 'Updated Test Objects',
            'description' => 'Updated description',
            'language' => 'en',
        ];
        
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/save/%d', $customObject->getId()),
            $payload
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        
        // Verify changes persisted
        $this->em->clear();
        $updatedObject = $this->em->find(CustomObject::class, $customObject->getId());
        
        $this->assertEquals(
            $newName,
            $updatedObject->getNameSingular(),
            'Object name should be updated'
        );
    }

    /**
     * @test
     * @testdox Custom Object can be deleted when empty
     */
    public function customObjectCanBeDeleted(): void
    {
        $customObject = $this->createTestCustomObject();
        $objectId = $customObject->getId();
        
        $this->client->request('POST', sprintf('/s/custom/object/delete/%d', $objectId));
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_OK,
            $response->getStatusCode(),
            'Deletion should return 200 OK'
        );
        
        // Verify object is deleted
        $this->em->clear();
        $deletedObject = $this->em->find(CustomObject::class, $objectId);
        
        $this->assertNull(
            $deletedObject,
            'Object should be removed from database'
        );
    }

    /**
     * @test
     * @testdox Custom Field can be added to Custom Object
     */
    public function customFieldCanBeAdded(): void
    {
        $customObject = $this->createTestCustomObject();
        
        $fieldPayload = [
            'label' => 'Test Field',
            'alias' => 'test_field_' . uniqid(),
            'type' => 'text',
            'customObject' => $customObject->getId(),
            'required' => false,
            'order' => 1,
        ];
        
        $this->client->request('POST', '/s/custom/field/save/text', $fieldPayload);
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_OK,
            $response->getStatusCode(),
            'Field creation should succeed'
        );
        
        // Verify field was added
        $this->em->clear();
        $reloadedObject = $this->em->find(CustomObject::class, $customObject->getId());
        
        $this->assertGreaterThan(
            0,
            $reloadedObject->getCustomFields()->count(),
            'Object should have at least one field'
        );
    }

    /**
     * @test
     * @testdox Permission check prevents unauthorized access
     */
    public function permissionCheckPreventsUnauthorizedAccess(): void
    {
        // Log out the test user
        $this->client->request('GET', '/s/logout');
        
        // Try to access custom objects without authentication
        $this->client->request('GET', '/s/custom/object/new');
        
        $response = $this->client->getResponse();
        
        $this->assertTrue(
            $response->isRedirect(),
            'Should redirect to login for unauthenticated users'
        );
    }

    /**
     * Helper method to create a test Custom Object
     */
    private function createTestCustomObject(): CustomObject
    {
        $customObject = new CustomObject();
        $customObject->setAlias('smoke_test_' . uniqid());
        $customObject->setNameSingular('Smoke Test Object');
        $customObject->setNamePlural('Smoke Test Objects');
        $customObject->setDescription('Created by smoke test');
        $customObject->setLanguage('en');
        
        $this->em->persist($customObject);
        $this->em->flush();
        
        return $customObject;
    }
}
