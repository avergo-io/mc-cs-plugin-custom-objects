<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Entity\Traits;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Soft Delete Trait
 * 
 * Provides soft delete functionality to prevent accidental data loss.
 * When an entity is soft deleted, it's marked with a deletedAt timestamp
 * rather than being permanently removed from the database.
 * 
 * Usage:
 * 1. Add this trait to your entity
 * 2. Add the deletedAt column to loadMetadata()
 * 3. Filter queries to exclude soft-deleted records
 */
trait SoftDeleteTrait
{
    /**
     * @var \DateTimeInterface|null
     */
    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $deletedAt = null;

    public function getDeletedAt(): ?\DateTimeInterface
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(?\DateTimeInterface $deletedAt): self
    {
        $this->deletedAt = $deletedAt;
        return $this;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    /**
     * Mark the entity as soft deleted
     * 
     * @return self
     */
    public function softDelete(): self
    {
        $this->deletedAt = new \DateTime();
        return $this;
    }

    /**
     * Restore a soft-deleted entity
     * 
     * @return self
     */
    public function restore(): self
    {
        $this->deletedAt = null;
        return $this;
    }
}
