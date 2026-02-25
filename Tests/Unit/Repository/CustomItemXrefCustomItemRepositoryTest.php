<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Repository;

use Doctrine\DBAL\Query\QueryBuilder as DBALQueryBuilder;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefCustomItem;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemXrefCustomItemRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CustomItemXrefCustomItemRepositoryTest extends TestCase
{
    /**
     * @var MockObject&EntityManager
     */
    private $entityManager;

    /**
     * @var MockObject&ClassMetadata
     */
    private $classMetadata;

    /**
     * @var MockObject&QueryBuilder
     */
    private $queryBuilder;

    /**
     * @var MockObject&AbstractQuery
     */
    private $query;

    /**
     * @var CustomItemXrefCustomItemRepository
     */
    private $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = $this->createMock(EntityManager::class);
        $this->classMetadata = $this->createMock(ClassMetadata::class);
        $this->queryBuilder  = $this->createMock(QueryBuilder::class);
        $this->query         = $this->createMock(AbstractQuery::class);

        $this->repository = new CustomItemXrefCustomItemRepository(
            $this->entityManager,
            $this->classMetadata
        );
    }

    public function testDeleteAllLinksForCustomItem(): void
    {
        $customItemId = 123;

        $this->queryBuilder->expects($this->once())
            ->method('delete')
            ->willReturnSelf();

        $this->queryBuilder->expects($this->once())
            ->method('where')
            ->with(CustomItemXrefCustomItem::TABLE_ALIAS.'.customItemLower = :customItemId')
            ->willReturnSelf();

        $this->queryBuilder->expects($this->once())
            ->method('orWhere')
            ->with(CustomItemXrefCustomItem::TABLE_ALIAS.'.customItemHigher = :customItemId')
            ->willReturnSelf();

        $this->queryBuilder->expects($this->once())
            ->method('setParameter')
            ->with('customItemId', $customItemId)
            ->willReturnSelf();

        $this->queryBuilder->expects($this->once())
            ->method('getQuery')
            ->willReturn($this->query);

        $this->query->expects($this->once())
            ->method('execute')
            ->willReturn(3);

        // Use reflection to inject mocked QueryBuilder
        $reflection = new \ReflectionClass($this->repository);
        $method     = $reflection->getMethod('createQueryBuilder');
        $method->setAccessible(true);

        // Mock createQueryBuilder by overriding entityManager behavior
        $this->entityManager->expects($this->once())
            ->method('createQueryBuilder')
            ->willReturn($this->queryBuilder);

        $this->repository->deleteAllLinksForCustomItem($customItemId);
    }

    public function testRepositoryExtendsCommonRepository(): void
    {
        $this->assertInstanceOf(\Mautic\CoreBundle\Entity\CommonRepository::class, $this->repository);
    }

    public function testDeleteAllLinksForCustomItemWithZeroId(): void
    {
        $customItemId = 0;

        $this->queryBuilder->method('delete')->willReturnSelf();
        $this->queryBuilder->method('where')->willReturnSelf();
        $this->queryBuilder->method('orWhere')->willReturnSelf();
        $this->queryBuilder->method('setParameter')->willReturnSelf();
        $this->queryBuilder->method('getQuery')->willReturn($this->query);

        $this->query->expects($this->once())
            ->method('execute')
            ->willReturn(0);

        $this->entityManager->method('createQueryBuilder')
            ->willReturn($this->queryBuilder);

        $this->repository->deleteAllLinksForCustomItem($customItemId);
    }
}
