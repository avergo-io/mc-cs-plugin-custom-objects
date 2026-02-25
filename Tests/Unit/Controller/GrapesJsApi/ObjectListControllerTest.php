<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Controller\GrapesJsApi;

use Doctrine\Common\Collections\ArrayCollection;
use MauticPlugin\CustomObjectsBundle\Controller\GrapesJsApi\ObjectListController;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomObjectPermissionProvider;
use PHPUnit\Framework\TestCase;

class ObjectListControllerTest extends TestCase
{
    public function testListActionReturnsJsonWithPublishedObjects(): void
    {
        // Arrange
        $object1 = $this->createMock(CustomObject::class);
        $object1->method('getId')->willReturn(1);
        $object1->method('getAlias')->willReturn('property');
        $object1->method('getNameSingular')->willReturn('Property');
        $object1->method('getNamePlural')->willReturn('Properties');
        $object1->method('getPublishedFields')->willReturn(new ArrayCollection());

        $object2 = $this->createMock(CustomObject::class);
        $object2->method('getId')->willReturn(2);
        $object2->method('getAlias')->willReturn('customer');
        $object2->method('getNameSingular')->willReturn('Customer');
        $object2->method('getNamePlural')->willReturn('Customers');
        $object2->method('getPublishedFields')->willReturn(new ArrayCollection());

        $model = $this->createMock(CustomObjectModel::class);
        $model->expects($this->once())
            ->method('getEntities')
            ->with($this->callback(function ($args) {
                return isset($args['filter']['force'][0]['column'])
                    && $args['filter']['force'][0]['column'] === 'e.isPublished'
                    && $args['filter']['force'][0]['value'] === true
                    && $args['orderBy'] === 'e.namePlural'
                    && $args['orderByDir'] === 'ASC';
            }))
            ->willReturn([$object1, $object2]);

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);
        $permissionProvider->expects($this->once())->method('canViewAtAll');

        $controller = new ObjectListController($model, $permissionProvider);

        // Act
        $response = $controller->listAction();

        // Assert
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('objects', $data);
        $this->assertCount(2, $data['objects']);
        $this->assertEquals('property', $data['objects'][0]['alias']);
        $this->assertEquals('Properties', $data['objects'][0]['namePlural']);
        $this->assertEquals('customer', $data['objects'][1]['alias']);
    }

    public function testListActionReturnsForbiddenWhenNoViewPermission(): void
    {
        $model = $this->createMock(CustomObjectModel::class);
        $model->expects($this->never())->method('getEntities');

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);
        $permissionProvider->method('canViewAtAll')
            ->willThrowException(new ForbiddenException('view'));

        $controller = new ObjectListController($model, $permissionProvider);

        $response = $controller->listAction();

        $this->assertEquals(403, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
    }

    public function testListActionIncludesFieldCountForEachObject(): void
    {
        $field1 = $this->createMock(\MauticPlugin\CustomObjectsBundle\Entity\CustomField::class);
        $field2 = $this->createMock(\MauticPlugin\CustomObjectsBundle\Entity\CustomField::class);

        $object = $this->createMock(CustomObject::class);
        $object->method('getId')->willReturn(1);
        $object->method('getAlias')->willReturn('property');
        $object->method('getNameSingular')->willReturn('Property');
        $object->method('getNamePlural')->willReturn('Properties');
        $object->method('getPublishedFields')->willReturn(new ArrayCollection([$field1, $field2]));

        $model = $this->createMock(CustomObjectModel::class);
        $model->method('getEntities')->willReturn([$object]);

        $permissionProvider = $this->createMock(CustomObjectPermissionProvider::class);

        $controller = new ObjectListController($model, $permissionProvider);
        $response = $controller->listAction();

        $data = json_decode($response->getContent(), true);
        $this->assertEquals(2, $data['objects'][0]['fieldCount']);
    }
}
