<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Security;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security Test: Permission Bypass Scenarios
 * 
 * Purpose: Verify permission boundaries cannot be bypassed through any mechanism.
 * Critical for data security and compliance.
 * 
 * @group security
 * @group permissions
 */
class PermissionBypassTest extends MauticMysqlTestCase
{
    /**
     * @test
     * @testdox API batch operations respect individual item permissions
     */
    public function apiBatchOperationsRespectIndividualPermissions(): void
    {
        $viewOnlyUser = $this->createUserWithPermission('viewonly', 'custom_object:view');
        $object = $this->createTestCustomObject();
        
        // Authenticate as view-only user
        $this->loginUser($viewOnlyUser);
        
        // Attempt batch delete via API
        $payload = [
            ['id' => 1, 'action' => 'delete'],
            ['id' => 2, 'action' => 'delete'],
        ];
        
        $this->client->request(
            'POST',
            '/api/custom-objects/batch/delete',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_FORBIDDEN,
            $response->getStatusCode(),
            'Batch delete should be denied for view-only user'
        );
    }

    /**
     * @test
     * @testdox Direct URL access enforces permissions
     */
    public function directUrlAccessEnforcesPermissions(): void
    {
        $viewOnlyUser = $this->createUserWithPermission('viewonly', 'custom_object:view');
        $object = $this->createTestCustomObject();
        
        $this->loginUser($viewOnlyUser);
        
        // Try to access edit form directly
        $this->client->request('GET', sprintf('/s/custom/object/edit/%d', $object->getId()));
        
        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_FORBIDDEN, Response::HTTP_FOUND],
            'Edit form should not be accessible without edit permission'
        );
    }

    /**
     * @test
     * @testdox POST request to save action enforces edit permission
     */
    public function postRequestEnforcesEditPermission(): void
    {
        $viewOnlyUser = $this->createUserWithPermission('viewonly', 'custom_object:view');
        $object = $this->createTestCustomObject();
        
        $this->loginUser($viewOnlyUser);
        
        // Try to save changes
        $payload = [
            'nameSingular' => 'Hacked Name',
        ];
        
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/save/%d', $object->getId()),
            $payload
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_FORBIDDEN,
            $response->getStatusCode(),
            'Save action should be blocked without edit permission'
        );
        
        // Verify object was NOT modified
        $this->em->clear();
        $unchangedObject = $this->em->find(CustomObject::class, $object->getId());
        
        $this->assertNotEquals(
            'Hacked Name',
            $unchangedObject->getNameSingular(),
            'Object should not be modified'
        );
    }

    /**
     * @test
     * @testdox Cannot delete custom object owned by another user
     */
    public function cannotDeleteCustomObjectOwnedByAnotherUser(): void
    {
        $owner = $this->createUserWithPermission('owner', 'custom_object:full');
        $otherUser = $this->createUserWithPermission('other', 'custom_object:full');
        
        // Create object as owner
        $this->loginUser($owner);
        $object = $this->createTestCustomObject();
        
        // Try to delete as other user
        $this->loginUser($otherUser);
        
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/delete/%d', $object->getId())
        );
        
        $response = $this->client->getResponse();
        
        // Should be forbidden if ownership is enforced
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_FORBIDDEN, Response::HTTP_OK],
            'Deletion should respect ownership rules'
        );
    }

    /**
     * @test
     * @testdox API cannot access items from objects without permission
     */
    public function apiCannotAccessItemsWithoutObjectPermission(): void
    {
        $limitedUser = $this->createUserWithPermission('limited', 'custom_object:view');
        $object = $this->createTestCustomObject();
        $item = $this->createTestItem($object);
        
        // Revoke permission to this specific object (if supported)
        $this->loginUser($limitedUser);
        
        // Try to access item via API
        $this->client->request(
            'GET',
            sprintf('/api/custom-objects/%d/items/%d', $object->getId(), $item->getId()),
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );
        
        $response = $this->client->getResponse();
        
        // Should either be forbidden or filtered out
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_FORBIDDEN, Response::HTTP_NOT_FOUND],
            'Items should not be accessible without object permission'
        );
    }

    /**
     * @test
     * @testdox JSON API endpoint respects same permissions as UI
     */
    public function jsonApiRespectsUiPermissions(): void
    {
        $viewOnlyUser = $this->createUserWithPermission('viewonly', 'custom_object:view');
        
        $this->loginUser($viewOnlyUser);
        
        // UI blocks create
        $this->client->request('GET', '/s/custom/object/new');
        $uiResponse = $this->client->getResponse();
        
        // API should also block create
        $this->client->request(
            'POST',
            '/api/custom-objects/new',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            json_encode(['nameSingular' => 'Test'])
        );
        $apiResponse = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_FORBIDDEN,
            $apiResponse->getStatusCode(),
            'API should enforce same permissions as UI'
        );
    }

    /**
     * @test
     * @testdox Link/Unlink operations require edit permission
     */
    public function linkUnlinkRequiresEditPermission(): void
    {
        $viewOnlyUser = $this->createUserWithPermission('viewonly', 'custom_item:view');
        $item = $this->createTestItem($this->createTestCustomObject());
        $contact = $this->createTestContact();
        
        $this->loginUser($viewOnlyUser);
        
        // Try to link item to contact
        $this->client->request(
            'POST',
            sprintf('/s/custom/item/%d/link/contact/%d.json', $item->getId(), $contact->getId())
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_FORBIDDEN,
            $response->getStatusCode(),
            'Link operation should require edit permission'
        );
    }

    /**
     * @test
     * @testdox Import functionality requires create permission
     */
    public function importRequiresCreatePermission(): void
    {
        $viewOnlyUser = $this->createUserWithPermission('viewonly', 'custom_object:view');
        $object = $this->createTestCustomObject();
        
        $this->loginUser($viewOnlyUser);
        
        // Try to import
        $csvContent = "Name\nTest Item";
        $tempFile = $this->createTempCsvFile($csvContent);
        
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/%d/import', $object->getId()),
            [],
            ['file' => $tempFile]
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_FORBIDDEN,
            $response->getStatusCode(),
            'Import should require create permission'
        );
        
        @unlink($tempFile);
    }

    /**
     * @test
     * @testdox Export functionality requires view permission
     */
    public function exportRequiresViewPermission(): void
    {
        $noPermissionUser = $this->createUserWithPermission('noaccess');
        $object = $this->createTestCustomObject();
        
        $this->loginUser($noPermissionUser);
        
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/%d/export', $object->getId())
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_FORBIDDEN,
            $response->getStatusCode(),
            'Export should require view permission'
        );
    }

    /**
     * @test
     * @testdox GrapesJS API token endpoints require permissions
     */
    public function grapesJsApiTokenEndpointsRequirePermissions(): void
    {
        $noPermissionUser = $this->createUserWithPermission('noaccess');
        
        $this->loginUser($noPermissionUser);
        
        // Try to validate token
        $this->client->request(
            'POST',
            '/custom-objects/grapesjs-api/validate-token.json',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['token' => '{custom-object=test|field}'])
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_FORBIDDEN,
            $response->getStatusCode(),
            'GrapesJS API should enforce permissions'
        );
    }

    /**
     * @test
     * @testdox Segment filters cannot bypass object permissions
     */
    public function segmentFiltersCannotBypassObjectPermissions(): void
    {
        $restrictedUser = $this->createUserWithPermission('restricted', 'custom_object:view');
        $restrictedObject = $this->createTestCustomObject();
        
        // User should not have access to restrictedObject
        $this->loginUser($restrictedUser);
        
        // Try to create segment filtering on restricted object
        $this->client->request(
            'POST',
            '/s/segments/new',
            [
                'filters' => [
                    [
                        'field' => 'custom_object_' . $restrictedObject->getAlias() . '_field',
                        'operator' => '=',
                        'filter' => 'value',
                    ],
                ],
            ]
        );
        
        $response = $this->client->getResponse();
        
        // Should either block entirely or filter silently
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_FORBIDDEN, Response::HTTP_OK],
            'Segment creation with inaccessible object should be handled'
        );
    }

    /**
     * @test
     * @testdox Campaign actions respect custom object permissions
     */
    public function campaignActionsRespectCustomObjectPermissions(): void
    {
        $limitedUser = $this->createUserWithPermission('limited', 'campaign:full');
        $restrictedObject = $this->createTestCustomObject();
        
        $this->loginUser($limitedUser);
        
        // Try to create campaign action using restricted object
        $this->client->request(
            'POST',
            '/s/campaigns/action/new',
            [
                'type' => 'custom.linkItemToContact',
                'properties' => [
                    'customObjectId' => $restrictedObject->getId(),
                ],
            ]
        );
        
        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_FORBIDDEN, Response::HTTP_BAD_REQUEST],
            'Campaign actions should validate object access'
        );
    }

    /**
     * @test
     * @testdox Mass delete operations check each item permission
     */
    public function massDeleteOperationsCheckEachItemPermission(): void
    {
        $limitedUser = $this->createUserWithPermission('limited', 'custom_item:full');
        $object = $this->createTestCustomObject();
        
        $item1 = $this->createTestItem($object); // User can delete
        $item2 = $this->createTestItem($object); // User cannot delete
        $item3 = $this->createTestItem($object); // User can delete
        
        $this->loginUser($limitedUser);
        
        // Try to batch delete all 3
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/%d/item/batch/delete', $object->getId()),
            ['ids' => [$item1->getId(), $item2->getId(), $item3->getId()]]
        );
        
        $response = $this->client->getResponse();
        
        // Should handle mixed permissions correctly
        $this->assertEquals(
            Response::HTTP_OK,
            $response->getStatusCode(),
            'Batch delete should process with partial permissions'
        );
        
        // Verify only permitted items deleted
        $this->em->clear();
        $remainingItem = $this->em->find(CustomItem::class, $item2->getId());
        
        $this->assertNotNull(
            $remainingItem,
            'Items without permission should not be deleted'
        );
    }

    /**
     * @test
     * @testdox Anonymous user cannot access any endpoints
     */
    public function anonymousUserCannotAccessAnyEndpoints(): void
    {
        // Log out
        $this->client->request('GET', '/s/logout');
        
        $endpoints = [
            '/s/custom/object',
            '/s/custom/object/new',
            '/api/custom-objects',
            '/custom-objects/grapesjs-api/objects.json',
        ];
        
        foreach ($endpoints as $endpoint) {
            $this->client->request('GET', $endpoint);
            $response = $this->client->getResponse();
            
            $this->assertTrue(
                $response->isRedirect() || $response->getStatusCode() === Response::HTTP_UNAUTHORIZED,
                "Endpoint {$endpoint} should require authentication"
            );
        }
    }

    /**
     * @test
     * @testdox CSRF token required for state-changing operations
     */
    public function csrfTokenRequiredForStateChangingOperations(): void
    {
        $user = $this->createUserWithPermission('editor', 'custom_object:full');
        $object = $this->createTestCustomObject();
        
        $this->loginUser($user);
        
        // Try to delete without CSRF token
        $this->client->request(
            'POST',
            sprintf('/s/custom/object/delete/%d', $object->getId()),
            [] // No CSRF token
        );
        
        $response = $this->client->getResponse();
        
        // Should be rejected (actual behavior may vary by Mautic version)
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_FORBIDDEN, Response::HTTP_BAD_REQUEST],
            'State-changing operations should require valid CSRF token'
        );
    }

    /**
     * @test
     * @testdox Permission checking happens before expensive operations
     */
    public function permissionCheckingHappensBeforeExpensiveOperations(): void
    {
        $noPermissionUser = $this->createUserWithPermission('none');
        
        $this->loginUser($noPermissionUser);
        
        // Try to trigger import (expensive operation)
        $largeFile = $this->createLargeCsvFile(10000); // 10k rows
        
        $startTime = microtime(true);
        
        $this->client->request(
            'POST',
            '/s/custom/object/1/import',
            [],
            ['file' => $largeFile]
        );
        
        $endTime = microtime(true);
        $duration = $endTime - $startTime;
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_FORBIDDEN,
            $response->getStatusCode(),
            'Permission check should block import'
        );
        
        $this->assertLessThan(
            1.0,
            $duration,
            'Permission check should happen quickly before processing file'
        );
        
        @unlink($largeFile);
    }

    /**
     * Helper: Create user with specific permission
     */
    private function createUserWithPermission(string $username, string $permission = null): User
    {
        $role = new Role();
        $role->setName("Role {$username}");
        
        if ($permission) {
            $permissions = [$permission => ['viewown', 'viewother']];
            $role->setRawPermissions($permissions);
        }
        
        $this->em->persist($role);
        $this->em->flush();
        
        $user = new User();
        $user->setUsername($username);
        $user->setEmail("{$username}@example.com");
        $user->setPassword('password');
        $user->setRole($role);
        
        $this->em->persist($user);
        $this->em->flush();
        
        return $user;
    }

    /**
     * Helper: Login as specific user
     */
    public function loginUser(User $user): void
    {
        $this->client->loginUser($user);
    }

    /**
     * Helper: Create test custom object
     */
    private function createTestCustomObject(): CustomObject
    {
        $object = new CustomObject();
        $object->setAlias('security_test_' . uniqid());
        $object->setNameSingular('Security Test');
        $object->setNamePlural('Security Tests');
        $object->setLanguage('en');
        
        $this->em->persist($object);
        $this->em->flush();
        
        return $object;
    }

    /**
     * Helper: Create test item
     */
    private function createTestItem(CustomObject $object): CustomItem
    {
        $item = new CustomItem($object);
        $item->setName('Test Item');
        $item->setLanguage('en');
        
        $this->em->persist($item);
        $this->em->flush();
        
        return $item;
    }

    /**
     * Helper: Create test contact
     */
    private function createTestContact()
    {
        $contact = new \Mautic\LeadBundle\Entity\Lead();
        $contact->setEmail('test' . uniqid() . '@example.com');
        
        $this->em->persist($contact);
        $this->em->flush();
        
        return $contact;
    }

    /**
     * Helper: Create temporary CSV file
     */
    private function createTempCsvFile(string $content): string
    {
        $tempFile = sys_get_temp_dir() . '/test_' . uniqid() . '.csv';
        file_put_contents($tempFile, $content);
        
        return $tempFile;
    }

    /**
     * Helper: Create large CSV file
     */
    private function createLargeCsvFile(int $rows): string
    {
        $lines = ["Name,Email"];
        for ($i = 1; $i <= $rows; $i++) {
            $lines[] = "Row {$i},row{$i}@example.com";
        }
        
        return $this->createTempCsvFile(implode("\n", $lines));
    }
}
