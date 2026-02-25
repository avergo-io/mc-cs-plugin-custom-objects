<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Controller\GrapesJsApi;

use Doctrine\Common\Collections\ArrayCollection;
use MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\FieldListController;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use PHPUnit\Framework\TestCase;

class FieldListControllerTest extends TestCase
{
    public function testListActionReturnsObjectAndFields(): void
    {
        // Arrange
        $field1 = $this->createMock(CustomField::class);
        $field1->method('getId')->willReturn(10);
        $field1->method('getAlias')->willReturn('address');
        $field1->method('getLabel')->willReturn('Address');
        $field1->method('getType')->willReturn('text');
        $field1->method('isRequired')->willReturn(true);
        $field1->method('getOrder')->willReturn(0);

        $field2 = $this->createMock(CustomField::class);
        $field2->method('getId')->willReturn(11);
        $field2->method('getAlias')->willReturn('price');
        $field2->method('getLabel')->willReturn('Price');
        $field2->method('getType')->willReturn('int');
        $field2->method('isRequired')->willReturn(false);
        $field2->method('getOrder')->willReturn(1);

        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(1);
        $customObject->method('getAlias')->willReturn('property');
        $customObject->method('getNameSingular')->willReturn('Property');
        $customObject->method('getNamePlural')->willReturn('Properties');
        $customObject->method('getPublishedFields')->willReturn(new ArrayCollection([$field1, $field2]));

        $model = $this->createMock(CustomObjectModel::class);
        $model->expects($this->once())
            ->method('fetchEntityByAlias')
            ->with('property')
            ->willReturn($customObject);

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);
        $permissionProvider->expects($this->once())->method('canViewAtAll');

        $controller = new FieldListController($model, $permissionProvider);

        // Act
        $response = $controller->listAction('property');

        // Assert
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        
        $this->assertArrayHasKey('object', $data);
        $this->assertEquals('property', $data['object']['alias']);
        $this->assertEquals('Property', $data['object']['nameSingular']);
        
        $this->assertArrayHasKey('fields', $data);
        $this->assertCount(2, $data['fields']);
        $this->assertEquals('address', $data['fields'][0]['alias']);
        $this->assertEquals('Address', $data['fields'][0]['label']);
        $this->assertTrue($data['fields'][0]['required']);
        $this->assertEquals('price', $data['fields'][1]['alias']);
        $this->assertFalse($data['fields'][1]['required']);
    }

    public function testListActionReturns404WhenObjectNotFound(): void
    {
        $model = $this->createMock(CustomObjectModel::class);
        $model->method('fetchEntityByAlias')
            ->willThrowException(new NotFoundException('Custom Object not found'));

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new FieldListController($model, $permissionProvider);
        $response = $controller->listAction('nonexistent');

        $this->assertEquals(404, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
        $this->assertStringContainsString('not found', $data['error']);
    }

    public function testListActionReturnsForbiddenWhenNoViewPermission(): void
    {
        $model = $this->createMock(CustomObjectModel::class);
        $model->expects($this->never())->method('fetchEntityByAlias');

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);
        $permissionProvider->method('canViewAtAll')
            ->willThrowException(new ForbiddenException('view'));

        $controller = new FieldListController($model, $permissionProvider);
        $response = $controller->listAction('property');

        $this->assertEquals(403, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
    }

    public function testListActionReturnsEmptyFieldsArrayWhenNoPublishedFields(): void
    {
        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(1);
        $customObject->method('getAlias')->willReturn('property');
        $customObject->method('getNameSingular')->willReturn('Property');
        $customObject->method('getNamePlural')->willReturn('Properties');
        $customObject->method('getPublishedFields')->willReturn(new ArrayCollection());

        $model = $this->createMock(CustomObjectModel::class);
        $model->method('fetchEntityByAlias')->willReturn($customObject);

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new FieldListController($model, $permissionProvider);
        $response = $controller->listAction('property');

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('fields', $data);
        $this->assertEmpty($data['fields']);
    }
}
