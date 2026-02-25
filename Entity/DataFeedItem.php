<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Entity;

use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;

/**
 * Normalized row storage for DataFeed items.
 *
 * Enables SQL-level WHERE filtering instead of loading all cached JSON into PHP.
 * Each row stores one item from the feed's data array as a JSON column, with
 * extracted indexed columns for common filter fields.
 */
class DataFeedItem
{
    public const TABLE_NAME  = 'custom_data_feed_item';
    public const TABLE_ALIAS = 'dfi';

    private ?int $id = null;
    private ?int $feedId = null;
    private ?array $itemData = null;
    private ?string $indexedName = null;
    private ?float $indexedNumeric = null;
    private ?\DateTimeInterface $dateAdded = null;

    public static function loadMetadata(\Doctrine\ORM\Mapping\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);
        $builder->setTable(self::TABLE_NAME);

        $builder->addId();
        $builder->addNamedField('feedId', 'integer', 'feed_id');
        $builder->addNamedField('itemData', 'json', 'item_data');
        $builder->addNullableField('indexedName', 'string', 'indexed_name');
        $builder->addNullableField('indexedNumeric', 'float', 'indexed_numeric');
        $builder->addNullableField('dateAdded', 'datetime', 'date_added');
    }

    /**
     * @return int|null The item ID.
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return int|null The parent DataFeed ID.
     */
    public function getFeedId(): ?int
    {
        return $this->feedId;
    }

    /**
     * @param int $feedId The parent DataFeed ID.
     */
    public function setFeedId(int $feedId): self
    {
        $this->feedId = $feedId;

        return $this;
    }

    /**
     * @return array|null The full item data as associative array.
     */
    public function getItemData(): ?array
    {
        return $this->itemData;
    }

    /**
     * @param array $itemData The item data to store.
     */
    public function setItemData(array $itemData): self
    {
        $this->itemData = $itemData;

        return $this;
    }

    /**
     * @return string|null Indexed name field for fast SQL WHERE lookups.
     */
    public function getIndexedName(): ?string
    {
        return $this->indexedName;
    }

    /**
     * @param string|null $indexedName Primary text field value for indexing.
     */
    public function setIndexedName(?string $indexedName): self
    {
        $this->indexedName = null !== $indexedName ? mb_substr($indexedName, 0, 255) : null;

        return $this;
    }

    /**
     * @return float|null Indexed numeric field for fast SQL WHERE comparisons.
     */
    public function getIndexedNumeric(): ?float
    {
        return $this->indexedNumeric;
    }

    /**
     * @param float|null $indexedNumeric Primary numeric field value for indexing.
     */
    public function setIndexedNumeric(?float $indexedNumeric): self
    {
        $this->indexedNumeric = $indexedNumeric;

        return $this;
    }

    /**
     * @return \DateTimeInterface|null When this item was cached.
     */
    public function getDateAdded(): ?\DateTimeInterface
    {
        return $this->dateAdded;
    }

    /**
     * @param \DateTimeInterface|null $dateAdded When this item was cached.
     */
    public function setDateAdded(?\DateTimeInterface $dateAdded): self
    {
        $this->dateAdded = $dateAdded;

        return $this;
    }
}
