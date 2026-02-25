<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Smoke;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use Symfony\Component\HttpFoundation\Response;

/**
 * Smoke Test: API Endpoints
 * 
 * Purpose: Verify all API endpoints are accessible and return valid responses.
 * API functionality is critical for integrations and external systems.
 * 
 * @group smoke
 * @group api
 */
class ApiEndpointsSmokeTest extends MauticMysqlTestCase
{
    private ?CustomObject $testObject = null;
    private ?CustomField $testField = null;
    private ?CustomItem $testItem = null;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->testObject = $this->createTestCustomObject();
        $this->testField = $this->createTestField();
        $this->testItem = $this->createTestItem();
    }

    /**
     * @test
     * @testdox API returns custom objects list
     */
    public function apiReturnsCustomObjectsList(): void
    {
        $this->client->request(
            'GET',
            '/api/custom-objects',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_OK,
            $response->getStatusCode(),
            'API should return 200 for objects list'
        );
        
        $data = json_decode($response->getContent(), true);
        
        $this->assertIsArray($data, 'Response should be valid JSON array');
        $this->assertArrayHasKey('customObjects', $data);
    }

    /**
     * @test
     * @testdox API returns single custom object
     */
    public function apiReturnsSingleCustomObject(): void
    {
        $this->client->request(
            'GET',
            sprintf('/api/custom-objects/%d', $this->testObject->getId()),
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        
        $data = json_decode($response->getContent(), true);
        
        $this->assertArrayHasKey('customObject', $data);
        $this->assertEquals(
            $this->testObject->getId(),
            $data['customObject']['id']
        );
    }

    /**
     * @test
     * @testdox API creates custom object
     */
    public function apiCreatesCustomObject(): void
    {
        $payload = [
            'alias' => 'api_test_' . uniqid(),
            'nameSingular' => 'API Test Object',
            'namePlural' => 'API Test Objects',
            'description' => 'Created via API',
            'language' => 'en',
        ];
        
        $this->client->request(
            'POST',
            '/api/custom-objects/new',
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
            ],
            json_encode($payload)
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_CREATED,
            $response->getStatusCode(),
            'API should return 201 for successful creation'
        );
        
        $data = json_decode($response->getContent(), true);
        
        $this->assertArrayHasKey('customObject', $data);
        $this->assertEquals($payload['alias'], $data['customObject']['alias']);
    }

    /**
     * @test
     * @testdox API updates custom object
     */
    public function apiUpdatesCustomObject(): void
    {
        $payload = [
            'nameSingular' => 'Updated via API',
            'description' => 'Updated description',
        ];
        
        $this->client->request(
            'PATCH',
            sprintf('/api/custom-objects/%d/edit', $this->testObject->getId()),
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
            ],
            json_encode($payload)
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        
        $data = json_decode($response->getContent(), true);
        
        $this->assertEquals(
            $payload['nameSingular'],
            $data['customObject']['nameSingular']
        );
    }

    /**
     * @test
     * @testdox API returns custom items list
     */
    public function apiReturnsCustomItemsList(): void
    {
        $this->client->request(
            'GET',
            sprintf('/api/custom-objects/%d/items', $this->testObject->getId()),
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        
        $data = json_decode($response->getContent(), true);
        
        $this->assertIsArray($data);
        $this->assertArrayHasKey('customItems', $data);
    }

    /**
     * @test
     * @testdox API returns single custom item
     */
    public function apiReturnsSingleCustomItem(): void
    {
        $this->client->request(
            'GET',
            sprintf(
                '/api/custom-objects/%d/items/%d',
                $this->testObject->getId(),
                $this->testItem->getId()
            ),
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        
        $data = json_decode($response->getContent(), true);
        
        $this->assertArrayHasKey('customItem', $data);
        $this->assertEquals($this->testItem->getId(), $data['customItem']['id']);
    }

    /**
     * @test
     * @testdox API handles authentication requirement
     */
    public function apiHandlesAuthenticationRequirement(): void
    {
        // Create a new client without authentication
        $unauthenticatedClient = static::createClient();
        
        $unauthenticatedClient->request(
            'GET',
            '/api/custom-objects',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );
        
        $response = $unauthenticatedClient->getResponse();
        
        $this->assertEquals(
            Response::HTTP_UNAUTHORIZED,
            $response->getStatusCode(),
            'API should require authentication'
        );
    }

    /**
     * @test
     * @testdox API returns 404 for non-existent resource
     */
    public function apiReturns404ForNonExistentResource(): void
    {
        $this->client->request(
            'GET',
            '/api/custom-objects/999999',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_NOT_FOUND,
            $response->getStatusCode(),
            'API should return 404 for non-existent resources'
        );
    }

    /**
     * @test
     * @testdox API validates required fields
     */
    public function apiValidatesRequiredFields(): void
    {
        $invalidPayload = [
            'description' => 'Missing required fields',
        ];
        
        $this->client->request(
            'POST',
            '/api/custom-objects/new',
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
            ],
            json_encode($invalidPayload)
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(
            Response::HTTP_BAD_REQUEST,
            $response->getStatusCode(),
            'API should reject invalid data with 400'
        );
        
        $data = json_decode($response->getContent(), true);
        
        $this->assertArrayHasKey('errors', $data);
    }

    /**
     * @test
     * @testdox API batch endpoint processes multiple items
     */
    public function apiBatchEndpointProcessesMultipleItems(): void
    {
        $batchPayload = [
            [
                'alias' => 'batch_1_' . uniqid(),
                'nameSingular' => 'Batch Object 1',
                'namePlural' => 'Batch Objects 1',
                'language' => 'en',
            ],
            [
                'alias' => 'batch_2_' . uniqid(),
                'nameSingular' => 'Batch Object 2',
                'namePlural' => 'Batch Objects 2',
                'language' => 'en',
            ],
        ];
        
        $this->client->request(
            'POST',
            '/api/custom-objects/batch/new',
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
            ],
            json_encode($batchPayload)
        );
        
        $response = $this->client->getResponse();
        
        $this->assertContains(
            $response->getStatusCode(),
            [Response::HTTP_OK, Response::HTTP_CREATED],
            'Batch API should accept multiple items'
        );
        
        $data = json_decode($response->getContent(), true);
        
        $this->assertIsArray($data);
        $this->assertCount(2, $data, 'Should process both items');
    }

    /**
     * @test
     * @testdox GrapesJS API endpoint returns objects list
     */
    public function grapesJsApiEndpointReturnsObjectsList(): void
    {
        $this->client->request(
            'GET',
            '/custom-objects/grapesjs-api/objects.json'
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        
        $data = json_decode($response->getContent(), true);
        
        $this->assertIsArray($data);
        $this->assertNotEmpty($data, 'Should return at least the test object');
    }

    /**
     * @test
     * @testdox GrapesJS API validates token syntax
     */
    public function grapesJsApiValidatesTokenSyntax(): void
    {
        $payload = [
            'token' => '{custom-object=' . $this->testObject->getAlias() . '|' . 
                       $this->testField->getAlias() . '}',
        ];
        
        $this->client->request(
            'POST',
            '/custom-objects/grapesjs-api/validate-token.json',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );
        
        $response = $this->client->getResponse();
        
        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
        
        $data = json_decode($response->getContent(), true);
        
        $this->assertArrayHasKey('valid', $data);
        $this->assertTrue($data['valid'], 'Valid token should be validated successfully');
    }

    /**
     * Helper: Create test Custom Object
     */
    private function createTestCustomObject(): CustomObject
    {
        $object = new CustomObject();
        $object->setAlias('api_test_' . uniqid());
        $object->setNameSingular('API Test');
        $object->setNamePlural('API Tests');
        $object->setDescription('For API testing');
        $object->setLanguage('en');
        
        $this->em->persist($object);
        $this->em->flush();
        
        return $object;
    }

    /**
     * Helper: Create test field
     */
    private function createTestField(): CustomField
    {
        $field = new CustomField();
        $field->setCustomObject($this->testObject);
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
     * Helper: Create test item
     */
    private function createTestItem(): CustomItem
    {
        $item = new CustomItem($this->testObject);
        $item->setName('API Test Item');
        $item->setLanguage('en');
        
        $this->em->persist($item);
        $this->em->flush();
        
        return $item;
    }
}
