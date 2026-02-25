<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Entity;

use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;
use Mautic\CoreBundle\Entity\FormEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Mapping\ClassMetadata;

class DataFeed extends FormEntity
{
    public const TABLE_NAME  = 'custom_data_feed';
    public const TABLE_ALIAS = 'df';

    private ?int $id = null;
    private ?string $name = null;
    private ?string $alias = null;
    private ?string $url = null;
    private int $refreshInterval = 3600;
    private array $fieldMapping = [];
    private ?array $cachedData = null;
    private ?\DateTimeInterface $lastFetched = null;

    public static function loadMetadata(\Doctrine\ORM\Mapping\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);
        $builder->setTable(self::TABLE_NAME);
        $builder->setCustomRepositoryClass(DataFeedRepository::class);

        $builder->addId();
        $builder->addNamedField('name', 'string', 'name');
        $builder->addNamedField('alias', 'string', 'alias');
        $builder->addNamedField('url', 'text', 'url');
        $builder->addNamedField('refreshInterval', 'integer', 'refresh_interval');
        $builder->addNamedField('fieldMapping', 'json', 'field_mapping');
        $builder->addNullableField('cachedData', 'json', 'cached_data');
        $builder->addNullableField('lastFetched', 'datetime', 'last_fetched');
    }

    public static function loadValidatorMetadata(ClassMetadata $metadata): void
    {
        $metadata->addPropertyConstraint('name', new Assert\NotBlank());
        $metadata->addPropertyConstraint('alias', new Assert\NotBlank());
        $metadata->addPropertyConstraint('url', new Assert\NotBlank());
        $metadata->addPropertyConstraint('url', new Assert\Url());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = $name;
        $this->isChanged('name', $name);

        return $this;
    }

    public function getAlias(): ?string
    {
        return $this->alias;
    }

    public function setAlias(?string $alias): self
    {
        $this->alias = $alias;
        $this->isChanged('alias', $alias);

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): self
    {
        $this->url = $url;
        $this->isChanged('url', $url);

        return $this;
    }

    public function getRefreshInterval(): int
    {
        return $this->refreshInterval;
    }

    public function setRefreshInterval(int $refreshInterval): self
    {
        $this->refreshInterval = $refreshInterval;

        return $this;
    }

    public function getFieldMapping(): array
    {
        return $this->fieldMapping;
    }

    public function setFieldMapping(array $fieldMapping): self
    {
        $this->fieldMapping = $fieldMapping;

        return $this;
    }

    public function getCachedData(): ?array
    {
        return $this->cachedData;
    }

    public function setCachedData(?array $cachedData): self
    {
        $this->cachedData = $cachedData;

        return $this;
    }

    public function getLastFetched(): ?\DateTimeInterface
    {
        return $this->lastFetched;
    }

    public function setLastFetched(?\DateTimeInterface $lastFetched): self
    {
        $this->lastFetched = $lastFetched;

        return $this;
    }

    public function isDueForRefresh(): bool
    {
        if (null === $this->lastFetched) {
            return true;
        }

        return (time() - $this->lastFetched->getTimestamp()) > $this->refreshInterval;
    }
}
