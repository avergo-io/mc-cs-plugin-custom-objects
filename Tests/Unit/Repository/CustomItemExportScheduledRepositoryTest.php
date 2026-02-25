<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Repository;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\ClassMetadata;
use MauticPlugin\CustomObjectsBundle\Repository\CustomItemExportSchedulerRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CustomItemExportSchedulerRepositoryTest extends TestCase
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
     * @var CustomItemExportSchedulerRepository
     */
    private $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entityManager = $this->createMock(EntityManager::class);
        $this->classMetadata = $this->createMock(ClassMetadata::class);

        $this->repository = new CustomItemExportSchedulerRepository(
            $this->entityManager,
            $this->classMetadata
        );
    }

    public function testRepositoryExtendsCommonRepository(): void
    {
        $this->assertInstanceOf(\Mautic\CoreBundle\Entity\CommonRepository::class, $this->repository);
    }

    public function testRepositoryHasCorrectEntityManager(): void
    {
        $reflection = new \ReflectionClass($this->repository);
        $property   = $reflection->getProperty('_em');
        $property->setAccessible(true);

        $this->assertSame($this->entityManager, $property->getValue($this->repository));
    }

    public function testRepositoryHasCorrectClassMetadata(): void
    {
        $reflection = new \ReflectionClass($this->repository);
        $property   = $reflection->getProperty('_class');
        $property->setAccessible(true);

        $this->assertSame($this->classMetadata, $property->getValue($this->repository));
    }
}
