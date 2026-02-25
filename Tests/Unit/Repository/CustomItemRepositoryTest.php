<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Repository;

use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Expr;
use Doctrine\ORM\QueryBuilder;
use Mautic\LeadBundle\Entity\Lead;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefContact;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefCustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemRepository;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\TestCase;

class CustomItemRepositoryTest extends TestCase
{
    private $entityManager;
    private $customObject;
    private $queryBuilder;
    private $contact;
    private $expr;
    private $query;

    /**
     * @var CustomItemRepository
     */
    private $customItemRepository;

    protected function setUp(): void
    {
        parent::setUp();

        defined('MAUTIC_TABLE_PREFIX') || define('MAUTIC_TABLE_PREFIX', '');

        $this->entityManager        = $this->createMock(EntityManager::class);
        $classMetadata              = $this->createMock(ClassMetadata::class);
        $this->customObject         = $this->createMock(CustomObject::class);
        $this->contact              = $this->createMock(Lead::class);
        $this->queryBuilder         = $this->createMock(QueryBuilder::class);
        $this->expr                 = $this->createMock(Expr::class);
        $this->query                = $this->createMock(AbstractQuery::class);
        $this->customItemRepository = new CustomItemRepository(
            $this->entityManager,
            $classMetadata
        );
    }

    public function testCountItemsLinkedToContact(): void
    {
        $count          = 33;
        $customObjectId = 43;
        $contactId      = 53;

        $this->mockQueryBuilder();
        $this->customObject->expects($this->once())
            ->method('getId')
            ->willReturn($customObjectId);

        $this->contact->expects($this->once())
            ->method('getId')
            ->willReturn($contactId);

        $this->expr->expects($this->once())
            ->method('countDistinct')
            ->with('CustomItem.id')
            ->willReturn('COUNT(CustomItem.id)');

        $this->queryBuilder->expects($this->exactly(3))
            ->method('select')
            ->withConsecutive(['CustomItem'], ['COUNT(CustomItem.id)'], ['IDENTITY(contactReference.customItem)']);

        $this->queryBuilder->expects($this->exactly(2))
            ->method('from')
            ->withConsecutive([null, 'CustomItem'], [CustomItemXrefContact::class, 'contactReference']);

        $this->queryBuilder->expects($this->any())
            ->method('where')
            ->withConsecutive(['CustomItem.customObject = :customObjectId'], ['contactReference.contact = :contactId']);

        $this->queryBuilder->expects($this->exactly(2))
            ->method('setParameter')
            ->withConsecutive(
                ['customObjectId', $customObjectId],
                ['contactId', $contactId]
            );

        $this->query->expects($this->once())
            ->method('getSingleScalarResult')
            ->willReturn($count);

        Assert::assertSame(
            $count,
            $this->customItemRepository->countItemsLinkedToContact(
                $this->customObject,
                $this->contact
            )
        );
    }

    public function testCountItemsLinkedToAnotherItem(): void
    {
        $count          = 33;
        $customObjectId = 43;
        $customItemId   = 53;
        $customItem     = $this->createMock(CustomItem::class);

        $this->mockQueryBuilder();
        $this->customObject->expects($this->once())
            ->method('getId')
            ->willReturn($customObjectId);

        $customItem->expects($this->once())
            ->method('getId')
            ->willReturn($customItemId);

        $this->expr->expects($this->once())
            ->method('countDistinct')
            ->with('CustomItem.id')
            ->willReturn('COUNT(CustomItem.id)');

        $this->queryBuilder->expects($this->exactly(4))
            ->method('select')
            ->withConsecutive(
                ['CustomItem'],
                ['COUNT(CustomItem.id)'],
                ['IDENTITY(lower.customItemLower)'],
                ['IDENTITY(higher.customItemHigher)']
            );

        $this->queryBuilder->expects($this->exactly(3))
            ->method('from')
            ->withConsecutive([null], [CustomItemXrefCustomItem::class], [CustomItemXrefCustomItem::class]);

        $this->queryBuilder->expects($this->exactly(3))
            ->method('where')
            ->withConsecutive(['CustomItem.customObject = :customObjectId'], ['lower.customItemHigher = :customItemId']);

        $this->queryBuilder->expects($this->once())
            ->method('andWhere')
            ->with(null);

        $this->queryBuilder->expects($this->exactly(2))
            ->method('setParameter')
            ->withConsecutive(
                ['customObjectId', $customObjectId],
                ['customItemId', $customItemId]
            );

        $this->query->expects($this->once())
            ->method('getSingleScalarResult')
            ->willReturn($count);

        Assert::assertSame(
            $count,
            $this->customItemRepository->countItemsLinkedToAnotherItem(
                $this->customObject,
                $customItem
            )
        );
    }

    public function testGetTableAlias(): void
    {
        Assert::assertSame(CustomItem::TABLE_ALIAS, $this->customItemRepository->getTableAlias());
    }

    public function testIncludeItemsLinkedToContact(): void
    {
        $this->entityManager->method('getExpressionBuilder')
            ->willReturn(new Expr());
        $this->entityManager->method('createQueryBuilder')
            ->willReturn(new QueryBuilder($this->entityManager));

        $queryBuilder = new QueryBuilder($this->entityManager);
        $contactId    = 53;

        $this->customItemRepository->includeItemsLinkedToContact($queryBuilder, $contactId);

        Assert::assertSame('SELECT WHERE CustomItem.id IN(SELECT IDENTITY(contactReference.customItem) FROM MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefContact contactReference WHERE contactReference.contact = :contactId)', $queryBuilder->getDQL());
        Assert::assertSame($contactId, $queryBuilder->getParameter('contactId')->getValue());
    }

    public function testExcludeItemsLinkedToContact(): void
    {
        $this->entityManager->method('getExpressionBuilder')
            ->willReturn(new Expr());
        $this->entityManager->method('createQueryBuilder')
            ->willReturn(new QueryBuilder($this->entityManager));

        $queryBuilder = new QueryBuilder($this->entityManager);
        $contactId    = 53;

        $this->customItemRepository->excludeItemsLinkedToContact($queryBuilder, $contactId);

        Assert::assertSame('SELECT WHERE CustomItem.id NOT IN(SELECT IDENTITY(contactReference.customItem) FROM MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefContact contactReference WHERE contactReference.contact = :contactId)', $queryBuilder->getDQL());
        Assert::assertSame($contactId, $queryBuilder->getParameter('contactId')->getValue());
    }

    public function testIncludeItemsLinkedToAnotherItem(): void
    {
        $this->entityManager->method('getExpressionBuilder')
            ->willReturn(new Expr());
        $this->entityManager->method('createQueryBuilder')
            ->willReturn(new QueryBuilder($this->entityManager));

        $queryBuilder = new QueryBuilder($this->entityManager);
        $customItemId = 53;

        $this->customItemRepository->includeItemsLinkedToAnotherItem($queryBuilder, $customItemId);

        Assert::assertSame('SELECT WHERE CustomItem.id IN(SELECT IDENTITY(lower.customItemLower) FROM MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefCustomItem lower WHERE lower.customItemHigher = :customItemId) OR CustomItem.id IN(SELECT IDENTITY(higher.customItemHigher) FROM MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefCustomItem lower, MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefCustomItem higher WHERE higher.customItemLower = :customItemId)', $queryBuilder->getDQL());
        Assert::assertSame($customItemId, $queryBuilder->getParameter('customItemId')->getValue());
    }

    public function testExcludeItemsLinkedToAnotherItem(): void
    {
        $this->entityManager->method('getExpressionBuilder')
            ->willReturn(new Expr());
        $this->entityManager->method('createQueryBuilder')
            ->willReturn(new QueryBuilder($this->entityManager));

        $queryBuilder = new QueryBuilder($this->entityManager);
        $customItemId = 53;

        $this->customItemRepository->excludeItemsLinkedToAnotherItem($queryBuilder, $customItemId);

        Assert::assertSame('SELECT WHERE CustomItem.id NOT IN(SELECT IDENTITY(lower.customItemLower) FROM MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefCustomItem lower WHERE lower.customItemHigher = :customItemId) AND CustomItem.id NOT IN(SELECT IDENTITY(higher.customItemHigher) FROM MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefCustomItem lower, MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefCustomItem higher WHERE higher.customItemLower = :customItemId)', $queryBuilder->getDQL());
        Assert::assertSame($customItemId, $queryBuilder->getParameter('customItemId')->getValue());
    }

    public function testCountItemsLinkedToContactsWithEmptyArray(): void
    {
        $result = $this->customItemRepository->countItemsLinkedToContacts(
            $this->customObject,
            []
        );

        Assert::assertSame([], $result);
    }

    public function testCountItemsLinkedToContactsReturnsIndexedArray(): void
    {
        $contactIds = [1, 2, 3];
        $customObjectId = 10;
        $queryResults = [
            ['contact_id' => 1, 'item_count' => 5],
            ['contact_id' => 2, 'item_count' => 3],
            ['contact_id' => 3, 'item_count' => 0],
        ];

        $this->customObject->expects($this->once())
            ->method('getId')
            ->willReturn($customObjectId);

        $this->mockQueryBuilder();
        $this->queryBuilder->expects($this->once())
            ->method('join')
            ->willReturnSelf();
        $this->queryBuilder->expects($this->once())
            ->method('groupBy')
            ->with('contactReference.contact')
            ->willReturnSelf();
        $this->queryBuilder->method('where')->willReturnSelf();
        $this->queryBuilder->method('andWhere')->willReturnSelf();
        $this->queryBuilder->method('setParameter')->willReturnSelf();

        $this->query->expects($this->once())
            ->method('getArrayResult')
            ->willReturn($queryResults);

        $result = $this->customItemRepository->countItemsLinkedToContacts(
            $this->customObject,
            $contactIds
        );

        Assert::assertSame([1 => 5, 2 => 3, 3 => 0], $result);
    }

    public function testGetItemsLinkedToContactsWithEmptyArray(): void
    {
        $result = $this->customItemRepository->getItemsLinkedToContacts(
            $this->customObject,
            []
        );

        Assert::assertSame([], $result);
    }

    public function testGetItemsLinkedToContactsReturnsIndexedResults(): void
    {
        $contactIds = [10, 20];
        
        // Create mock items and contact references
        $mockContact1 = $this->createMock(Lead::class);
        $mockContact1->method('getId')->willReturn(10);
        
        $mockContact2 = $this->createMock(Lead::class);
        $mockContact2->method('getId')->willReturn(20);

        $mockXref1 = $this->createMock(CustomItemXrefContact::class);
        $mockXref1->method('getContact')->willReturn($mockContact1);

        $mockXref2 = $this->createMock(CustomItemXrefContact::class);
        $mockXref2->method('getContact')->willReturn($mockContact2);

        $mockItem1 = $this->createMock(CustomItem::class);
        $mockItem1->method('getContactReferences')->willReturn([$mockXref1]);

        $mockItem2 = $this->createMock(CustomItem::class);
        $mockItem2->method('getContactReferences')->willReturn([$mockXref2]);

        $queryResults = [$mockItem1, $mockItem2];

        $this->mockQueryBuilder();
        $this->queryBuilder->method('join')->willReturnSelf();
        $this->queryBuilder->method('where')->willReturnSelf();
        $this->queryBuilder->method('andWhere')->willReturnSelf();
        $this->queryBuilder->method('setParameter')->willReturnSelf();

        $this->query->expects($this->once())
            ->method('getResult')
            ->willReturn($queryResults);

        $result = $this->customItemRepository->getItemsLinkedToContacts(
            $this->customObject,
            $contactIds
        );

        Assert::assertIsArray($result);
        Assert::assertArrayHasKey(10, $result);
        Assert::assertArrayHasKey(20, $result);
        Assert::assertContains($mockItem1, $result[10]);
        Assert::assertContains($mockItem2, $result[20]);
    }

    private function mockQueryBuilder(): void
    {
        $this->entityManager->method('createQueryBuilder')->willReturn($this->queryBuilder);
        $this->queryBuilder->method('select')->willReturnSelf();
        $this->queryBuilder->method('from')->willReturnSelf();
        $this->queryBuilder->method('expr')->willReturn($this->expr);
        $this->queryBuilder->method('getQuery')->willReturn($this->query);
    }
}
