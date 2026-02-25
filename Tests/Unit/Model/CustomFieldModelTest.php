<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Model;

use Doctrine\ORM\Tools\Pagination\Paginator;
use Mautic\CoreBundle\Helper\DateTimeHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Model\CustomFieldModel;
use MauticPlugin\CustomObjectsBundle\Provider\CustomFieldPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Repository\CustomFieldRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CustomFieldModelTest extends TestCase
{
    /**
     * @var MockObject&CustomFieldRepository
     */
    private $customFieldRepository;

    /**
     * @var MockObject&CustomFieldPermissionProvider
     */
    private $permissionProvider;

    /**
     * @var MockObject&UserHelper
     */
    private $userHelper;

    /**
     * @var MockObject&User
     */
    private $user;

    /**
     * @var CustomFieldModel
     */
    private $model;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customFieldRepository = $this->createMock(CustomFieldRepository::class);
        $this->permissionProvider    = $this->createMock(CustomFieldPermissionProvider::class);
        $this->userHelper            = $this->createMock(UserHelper::class);
        $this->user                  = $this->createMock(User::class);

        $this->model = new CustomFieldModel(
            $this->customFieldRepository,
            $this->permissionProvider,
            $this->userHelper
        );
    }

    public function testSetMetadataForNewEntity(): void
    {
        $customField = $this->createMock(CustomField::class);

        $this->user->method('getName')->willReturn('John Doe');
        $this->user->method('getId')->willReturn(123);
        $this->userHelper->method('getUser')->willReturn($this->user);

        $customField->method('isNew')->willReturn(true);
        $customField->method('getAlias')->willReturnOnConsecutiveCalls(null, 'field-name', 'field-name');
        $customField->method('getName')->willReturn('Field Name');

        $customField->expects($this->once())
            ->method('setCreatedBy')
            ->with($this->user);

        $customField->expects($this->once())
            ->method('setCreatedByUser')
            ->with('John Doe');

        $customField->expects($this->once())
            ->method('setDateAdded')
            ->with($this->isInstanceOf(\DateTimeInterface::class));

        $customField->expects($this->once())
            ->method('setModifiedBy')
            ->with($this->user);

        $customField->expects($this->once())
            ->method('setModifiedByUser')
            ->with('John Doe');

        $customField->expects($this->once())
            ->method('setDateModified')
            ->with($this->isInstanceOf(\DateTimeInterface::class));

        $customField->expects($this->once())
            ->method('setAlias')
            ->with('field-name');

        $this->customFieldRepository->method('isAliasUnique')
            ->willReturn(false);

        $result = $this->model->setMetadata($customField);

        $this->assertSame($customField, $result);
    }

    public function testSetMetadataForExistingEntity(): void
    {
        $customField = $this->createMock(CustomField::class);

        $this->user->method('getName')->willReturn('Jane Doe');
        $this->userHelper->method('getUser')->willReturn($this->user);

        $customField->method('isNew')->willReturn(false);
        $customField->method('getAlias')->willReturn('existing-field');

        $customField->expects($this->never())->method('setCreatedBy');
        $customField->expects($this->never())->method('setCreatedByUser');
        $customField->expects($this->never())->method('setDateAdded');

        $customField->expects($this->once())
            ->method('setModifiedBy')
            ->with($this->user);

        $customField->expects($this->once())
            ->method('setModifiedByUser')
            ->with('Jane Doe');

        $customField->expects($this->once())
            ->method('setDateModified')
            ->with($this->isInstanceOf(\DateTimeInterface::class));

        $this->customFieldRepository->method('isAliasUnique')->willReturn(false);

        $result = $this->model->setMetadata($customField);

        $this->assertSame($customField, $result);
    }

    public function testSetAliasWhenAliasIsNotUnique(): void
    {
        $customField = $this->createMock(CustomField::class);

        $customField->method('getAlias')->willReturn('test-field');
        $customField->method('getId')->willReturn(123);

        $this->customFieldRepository->method('isAliasUnique')
            ->willReturnOnConsecutiveCalls(true, true, false);

        $customField->expects($this->once())
            ->method('setAlias')
            ->with('test-field2');

        $result = $this->model->setAlias($customField);

        $this->assertSame($customField, $result);
    }

    public function testSetAliasWhenAliasIsUnique(): void
    {
        $customField = $this->createMock(CustomField::class);

        $customField->method('getAlias')->willReturn('unique-field');
        $customField->method('getId')->willReturn(456);

        $this->customFieldRepository->method('isAliasUnique')->willReturn(false);

        $customField->expects($this->never())->method('setAlias');

        $result = $this->model->setAlias($customField);

        $this->assertSame($customField, $result);
    }

    public function testFetchEntitySuccess(): void
    {
        $customField = $this->createMock(CustomField::class);

        $this->customFieldRepository->method('getEntity')
            ->with(123)
            ->willReturn($customField);

        $result = $this->model->fetchEntity(123);

        $this->assertSame($customField, $result);
    }

    public function testFetchEntityThrowsNotFoundException(): void
    {
        $this->customFieldRepository->method('getEntity')
            ->with(999)
            ->willReturn(null);

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('Custom Field with ID = 999 was not found');

        $this->model->fetchEntity(999);
    }

    public function testFetchCustomFieldsForObject(): void
    {
        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(10);

        $customField1 = $this->createMock(CustomField::class);
        $customField2 = $this->createMock(CustomField::class);

        $expectedArgs = [
            'filter' => [
                'force' => [
                    [
                        'column' => 'e.customObject',
                        'value'  => 10,
                        'expr'   => 'eq',
                    ],
                    [
                        'column' => 'e.isPublished',
                        'value'  => true,
                        'expr'   => 'eq',
                    ],
                ],
            ],
            'orderBy'          => 'e.order',
            'orderByDir'       => 'ASC',
            'ignore_paginator' => true,
        ];

        $this->customFieldRepository->method('getEntities')
            ->with($expectedArgs)
            ->willReturn([$customField1, $customField2]);

        $this->permissionProvider->method('isGranted')->willReturn(true);

        $result = $this->model->fetchCustomFieldsForObject($customObject);

        $this->assertCount(2, $result);
        $this->assertContains($customField1, $result);
        $this->assertContains($customField2, $result);
    }

    public function testFetchEntitiesWithviewotherPermission(): void
    {
        $this->permissionProvider->expects($this->once())
            ->method('isGranted')
            ->with('viewother')
            ->willReturn(true);

        $this->customFieldRepository->method('getEntities')
            ->with([])
            ->willReturn([]);

        $result = $this->model->fetchEntities([]);

        $this->assertIsArray($result);
    }

    public function testFetchEntitiesWithoutViewOtherPermission(): void
    {
        $this->user->method('getId')->willReturn(42);
        $this->userHelper->method('getUser')->willReturn($this->user);

        $this->permissionProvider->expects($this->once())
            ->method('isGranted')
            ->with('viewother')
            ->willThrowException(new ForbiddenException('viewother'));

        $expectedArgs = [
            'filter' => [
                'force' => [
                    [
                        'column' => 'e.createdBy',
                        'expr'   => 'eq',
                        'value'  => 42,
                    ],
                ],
            ],
        ];

        $this->customFieldRepository->expects($this->once())
            ->method('getEntities')
            ->with($expectedArgs)
            ->willReturn([]);

        $result = $this->model->fetchEntities([]);

        $this->assertIsArray($result);
    }

    public function testGetRepository(): void
    {
        $result = $this->model->getRepository();

        $this->assertSame($this->customFieldRepository, $result);
    }

    public function testGetPermissionBase(): void
    {
        $this->assertSame('custom_fields:custom_fields', $this->model->getPermissionBase());
    }

    public function testSetAliasGeneratesFromNameWhenAliasIsEmpty(): void
    {
        $customField = $this->createMock(CustomField::class);

        $customField->method('getAlias')->willReturnOnConsecutiveCalls('', 'field-name');
        $customField->method('getName')->willReturn('Field Name');
        $customField->method('getId')->willReturn(789);

        $customField->expects($this->once())
            ->method('setAlias')
            ->with('field-name');

        $this->customFieldRepository->method('isAliasUnique')->willReturn(false);

        $result = $this->model->setAlias($customField);

        $this->assertSame($customField, $result);
    }
}
