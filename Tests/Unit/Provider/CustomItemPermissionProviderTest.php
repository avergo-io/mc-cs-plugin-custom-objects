<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Provider;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\ForbiddenException;
use MauticPlugin\CustomObjectsBundle\Provider\CustomItemPermissionProvider;
use MauticPlugin\CustomObjectsBundle\Security\Permissions\CustomObjectPermissions;
use PHPUnit\Framework\TestCase;

class CustomItemPermissionProviderTest extends TestCase
{
    private $corePermissionsMock;
    private CustomItemPermissionProvider $provider;

    protected function setUp(): void
    {
        $this->corePermissionsMock = $this->createMock(CorePermissions::class);
        $this->provider = new CustomItemPermissionProvider($this->corePermissionsMock);
    }

    public function testHasEntityAccessWithNullCreatedBy(): void
    {
        // SECURITY FIX TEST: Ensures null createdBy is treated as user ID 0 (system)
        // This prevents authorization bypass for system-created entities
        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(1);

        $customItem = $this->createMock(CustomItem::class);
        $customItem->method('getCustomObject')->willReturn($customObject);
        $customItem->method('getCreatedBy')->willReturn(null); // System-created entity
        $customItem->method('getId')->willReturn(100);

        // Expect CreatedBy to be coalesced to 0 when null
        $this->corePermissionsMock
            ->expects($this->once())
            ->method('hasEntityAccess')
            ->with(
                CustomObjectPermissions::NAME.':1:view'.'own',
                CustomObjectPermissions::NAME.':1:view'.'other',
                0 // null should be converted to 0
            )
            ->willReturn(true);

        // Should not throw exception when permission is granted
        $this->provider->hasEntityAccess('view', $customItem);
        $this->addToAssertionCount(1);
    }

    public function testHasEntityAccessWithValidCreatedBy(): void
    {
        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(1);

        $customItem = $this->createMock(CustomItem::class);
        $customItem->method('getCustomObject')->willReturn($customObject);
        $customItem->method('getCreatedBy')->willReturn(42); // Regular user-created entity
        $customItem->method('getId')->willReturn(100);

        $this->corePermissionsMock
            ->expects($this->once())
            ->method('hasEntityAccess')
            ->with(
                CustomObjectPermissions::NAME.':1:edit'.'own',
                CustomObjectPermissions::NAME.':1:edit'.'other',
                42 // Should pass through actual user ID
            )
            ->willReturn(true);

        $this->provider->hasEntityAccess('edit', $customItem);
        $this->addToAssertionCount(1);
    }

    public function testHasEntityAccessThrowsForbiddenWhenDenied(): void
    {
        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(1);

        $customItem = $this->createMock(CustomItem::class);
        $customItem->method('getCustomObject')->willReturn($customObject);
        $customItem->method('getCreatedBy')->willReturn(42);
        $customItem->method('getId')->willReturn(100);

        $this->corePermissionsMock
            ->method('hasEntityAccess')
            ->willReturn(false);

        $this->expectException(ForbiddenException::class);
        $this->provider->hasEntityAccess('delete', $customItem);
    }

    public function testCanViewWithNullCreatedBy(): void
    {
        // Test the public canView() method which internally calls hasEntityAccess()
        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(1);

        $customItem = $this->createMock(CustomItem::class);
        $customItem->method('getCustomObject')->willReturn($customObject);
        $customItem->method('getCreatedBy')->willReturn(null);
        $customItem->method('getId')->willReturn(100);

        $this->corePermissionsMock
            ->method('hasEntityAccess')
            ->with(
                $this->anything(),
                $this->anything(),
                0 // null converted to 0
            )
            ->willReturn(true);

        $this->provider->canView($customItem);
        $this->addToAssertionCount(1);
    }

    public function testCanEditWithNullCreatedBy(): void
    {
        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(1);

        $customItem = $this->createMock(CustomItem::class);
        $customItem->method('getCustomObject')->willReturn($customObject);
        $customItem->method('getCreatedBy')->willReturn(null);
        $customItem->method('getId')->willReturn(100);

        $this->corePermissionsMock
            ->method('hasEntityAccess')
            ->with(
                $this->anything(),
                $this->anything(),
                0
            )
            ->willReturn(true);

        $this->provider->canEdit($customItem);
        $this->addToAssertionCount(1);
    }

    public function testCanDeleteWithNullCreatedBy(): void
    {
        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(1);

        $customItem = $this->createMock(CustomItem::class);
        $customItem->method('getCustomObject')->willReturn($customObject);
        $customItem->method('getCreatedBy')->willReturn(null);
        $customItem->method('getId')->willReturn(100);

        $this->corePermissionsMock
            ->method('hasEntityAccess')
            ->with(
                $this->anything(),
                $this->anything(),
                0
            )
            ->willReturn(true);

        $this->provider->canDelete($customItem);
        $this->addToAssertionCount(1);
    }

    public function testCanCloneWithNullCreatedByChecksCreateAndView(): void
    {
        $customObject = $this->createMock(CustomObject::class);
        $customObject->method('getId')->willReturn(1);

        $customItem = $this->createMock(CustomItem::class);
        $customItem->method('getCustomObject')->willReturn($customObject);
        $customItem->method('getCreatedBy')->willReturn(null);
        $customItem->method('getId')->willReturn(100);

        // canClone checks both 'create' permission and 'view' entity access
        $this->corePermissionsMock
            ->expects($this->exactly(2))
            ->method($this->logicalOr('isGranted', 'hasEntityAccess'))
            ->willReturn(true);

        $this->provider->canClone($customItem);
        $this->addToAssertionCount(1);
    }
}
