<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Entity;

use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;

class SavedModuleTemplate
{
    public const TABLE_NAME = 'custom_object_saved_module_templates';

    private ?int $id = null;
    private string $name = '';
    private string $moduleTypeId = '';
    private ?string $traitValues = null;
    private ?string $category = null;
    private ?string $thumbnailHtml = null;
    private ?int $createdBy = null;
    private ?\DateTimeInterface $dateAdded = null;
    private bool $isShared = true;
    private ?int $sourceMarketplaceTemplateId = null;
    private ?string $sourceVersion = null;

    public static function loadMetadata(\Doctrine\ORM\Mapping\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);
        $builder->setTable(self::TABLE_NAME);

        $builder->addId();

        $builder->addField('name', 'string', ['length' => 255]);

        $builder->addNamedField('moduleTypeId', 'string', 'module_type_id', false, ['length' => 100]);

        $builder->addNamedField('traitValues', 'text', 'trait_values', true);

        $builder->addField('category', 'string', ['nullable' => true, 'length' => 100]);

        $builder->addNamedField('thumbnailHtml', 'text', 'thumbnail_html', true);

        $builder->addNamedField('createdBy', 'integer', 'created_by', true);

        $builder->addNamedField('dateAdded', 'datetime', 'date_added', true);

        $builder->addNamedField('isShared', 'boolean', 'is_shared');

        $builder->addNamedField('sourceMarketplaceTemplateId', 'integer', 'source_marketplace_template_id', true);

        $builder->addNamedField('sourceVersion', 'string', 'source_version', true, ['length' => 20]);

        $builder->addIndex(['source_marketplace_template_id'], 'idx_saved_template_marketplace_source');
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getModuleTypeId(): string
    {
        return $this->moduleTypeId;
    }

    public function setModuleTypeId(string $moduleTypeId): self
    {
        $this->moduleTypeId = $moduleTypeId;

        return $this;
    }

    public function getTraitValues(): ?array
    {
        if (null === $this->traitValues) {
            return null;
        }

        return json_decode($this->traitValues, true) ?: [];
    }

    public function setTraitValues(?array $traitValues): self
    {
        $this->traitValues = null !== $traitValues ? json_encode($traitValues) : null;

        return $this;
    }

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function setCategory(?string $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function getThumbnailHtml(): ?string
    {
        return $this->thumbnailHtml;
    }

    public function setThumbnailHtml(?string $thumbnailHtml): self
    {
        $this->thumbnailHtml = $thumbnailHtml;

        return $this;
    }

    public function getCreatedBy(): ?int
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?int $createdBy): self
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getDateAdded(): ?\DateTimeInterface
    {
        return $this->dateAdded;
    }

    public function setDateAdded(?\DateTimeInterface $dateAdded): self
    {
        $this->dateAdded = $dateAdded;

        return $this;
    }

    public function getIsShared(): bool
    {
        return $this->isShared;
    }

    public function setIsShared(bool $isShared): self
    {
        $this->isShared = $isShared;

        return $this;
    }

    public function getSourceMarketplaceTemplateId(): ?int
    {
        return $this->sourceMarketplaceTemplateId;
    }

    public function setSourceMarketplaceTemplateId(?int $sourceMarketplaceTemplateId): self
    {
        $this->sourceMarketplaceTemplateId = $sourceMarketplaceTemplateId;

        return $this;
    }

    public function getSourceVersion(): ?string
    {
        return $this->sourceVersion;
    }

    public function setSourceVersion(?string $sourceVersion): self
    {
        $this->sourceVersion = $sourceVersion;

        return $this;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'moduleTypeId' => $this->moduleTypeId,
            'traitValues' => $this->getTraitValues(),
            'category' => $this->category,
            'thumbnailHtml' => $this->thumbnailHtml,
            'createdBy' => $this->createdBy,
            'dateAdded' => $this->dateAdded?->format('Y-m-d H:i:s'),
            'isShared' => $this->isShared,
            'sourceMarketplaceTemplateId' => $this->sourceMarketplaceTemplateId,
            'sourceVersion' => $this->sourceVersion,
        ];
    }
}
