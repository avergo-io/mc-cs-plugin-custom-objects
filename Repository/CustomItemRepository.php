<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Repository;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\QueryBuilder;
use Mautic\CoreBundle\Entity\CommonRepository;
use Mautic\LeadBundle\Entity\Lead;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefContact;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItemXrefCustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Exception\DuplicateUniqueHashException;

class CustomItemRepository extends CommonRepository
{
    use DbalQueryTrait;

    public function countItemsLinkedToContact(CustomObject $customObject, Lead $contact): int
    {
        $queryBuilder = $this->createQueryBuilder(CustomItem::TABLE_ALIAS);
        $queryBuilder->select($queryBuilder->expr()->countDistinct(CustomItem::TABLE_ALIAS.'.id'));
        $queryBuilder->where(CustomItem::TABLE_ALIAS.'.customObject = :customObjectId');
        $queryBuilder->setParameter('customObjectId', $customObject->getId());
        $this->includeItemsLinkedToContact($queryBuilder, (int) $contact->getId());

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }

    public function countItemsLinkedToAnotherItem(CustomObject $customObject, CustomItem $customItem): int
    {
        $queryBuilder = $this->createQueryBuilder(CustomItem::TABLE_ALIAS);
        $queryBuilder->select($queryBuilder->expr()->countDistinct(CustomItem::TABLE_ALIAS.'.id'));
        $queryBuilder->where(CustomItem::TABLE_ALIAS.'.customObject = :customObjectId');
        $queryBuilder->setParameter('customObjectId', $customObject->getId());
        $this->includeItemsLinkedToAnotherItem($queryBuilder, (int) $customItem->getId());

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }

    public function includeItemsLinkedToContact(QueryBuilder $queryBuilder, int $contactId): void
    {
        $queryBuilder->andWhere($queryBuilder->expr()->in(CustomItem::TABLE_ALIAS.'.id', $this->createContactReferencesBuilder()->getDQL()));
        $queryBuilder->setParameter('contactId', $contactId);
    }

    public function excludeItemsLinkedToContact(QueryBuilder $queryBuilder, int $contactId): void
    {
        $queryBuilder->andWhere($queryBuilder->expr()->notIn(CustomItem::TABLE_ALIAS.'.id', $this->createContactReferencesBuilder()->getDQL()));
        $queryBuilder->setParameter('contactId', $contactId);
    }

    public function includeItemsLinkedToAnotherItem(QueryBuilder $queryBuilder, int $customItemId): void
    {
        $exprBuilder = $queryBuilder->expr();

        $queryBuilder->andWhere($exprBuilder->orX(
            $exprBuilder->in(CustomItem::TABLE_ALIAS.'.id', $this->createLowerItemReferencesBuilder()->getDQL()),
            $exprBuilder->in(CustomItem::TABLE_ALIAS.'.id', $this->createHigherItemReferencesBuilder()->getDQL())
        ));
        $queryBuilder->setParameter('customItemId', $customItemId);
    }

    public function excludeItemsLinkedToAnotherItem(QueryBuilder $queryBuilder, int $customItemId): void
    {
        $exprBuilder = $queryBuilder->expr();

        $queryBuilder->andWhere($exprBuilder->notIn(CustomItem::TABLE_ALIAS.'.id', $this->createLowerItemReferencesBuilder()->getDQL()));
        $queryBuilder->andWhere($exprBuilder->notIn(CustomItem::TABLE_ALIAS.'.id', $this->createHigherItemReferencesBuilder()->getDQL()));
        $queryBuilder->setParameter('customItemId', $customItemId);
    }

    /**
     * Used by internal Mautic methods. Use the contstant difectly instead.
     */
    public function getTableAlias(): string
    {
        return CustomItem::TABLE_ALIAS;
    }

    /**
     * @throws \Doctrine\ORM\NonUniqueResultException
     * @throws \Doctrine\ORM\NoResultException
     */
    public function getItemCount(int $customObjectId): int
    {
        $queryBuilder = $this->getEntityManager()->createQueryBuilder();
        $queryBuilder->select('count('.CustomItem::TABLE_ALIAS.'.id)');
        $queryBuilder->from(CustomItem::class, CustomItem::TABLE_ALIAS);
        $queryBuilder->where(CustomItem::TABLE_ALIAS.'.customObject = :customObjectId');
        $queryBuilder->setParameter('customObjectId', $customObjectId);
        $queryBuilder->setMaxResults(1);

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }

    private function createContactReferencesBuilder(): QueryBuilder
    {
        $queryBuilder = $this->getEntityManager()->createQueryBuilder();
        $queryBuilder->select('IDENTITY(contactReference.customItem)');
        $queryBuilder->from(CustomItemXrefContact::class, 'contactReference');
        $queryBuilder->where('contactReference.contact = :contactId');

        return $queryBuilder;
    }

    private function createLowerItemReferencesBuilder(): QueryBuilder
    {
        $queryBuilder = $this->getEntityManager()->createQueryBuilder();
        $queryBuilder->select('IDENTITY(lower.customItemLower)');
        $queryBuilder->from(CustomItemXrefCustomItem::class, 'lower');
        $queryBuilder->where('lower.customItemHigher = :customItemId');

        return $queryBuilder;
    }

    private function createHigherItemReferencesBuilder(): QueryBuilder
    {
        $queryBuilder = $this->getEntityManager()->createQueryBuilder();
        $queryBuilder->select('IDENTITY(higher.customItemHigher)');
        $queryBuilder->from(CustomItemXrefCustomItem::class, 'higher');
        $queryBuilder->where('higher.customItemLower = :customItemId');

        return $queryBuilder;
    }

    /**
     * Count items linked to multiple contacts in a single query.
     * Eliminates N+1 pattern when displaying contact lists.
     *
     * @param CustomObject $customObject
     * @param array<int> $contactIds
     * @return array<int, int> Array indexed by contact ID with item counts
     */
    public function countItemsLinkedToContacts(CustomObject $customObject, array $contactIds): array
    {
        if (empty($contactIds)) {
            return [];
        }

        $qb = $this->createContactReferencesBuilder();

        $result = $qb->select('IDENTITY(contactReference.contact) as contact_id, COUNT(DISTINCT contactReference.customItem) as item_count')
            ->join(CustomItem::class, CustomItem::TABLE_ALIAS, 'WITH', 'contactReference.customItem = '.CustomItem::TABLE_ALIAS.'.id')
            ->where(CustomItem::TABLE_ALIAS.'.customObject = :object')
            ->andWhere('contactReference.contact IN (:contactIds)')
            ->groupBy('contactReference.contact')
            ->setParameter('object', $customObject)
            ->setParameter('contactIds', $contactIds)
            ->getQuery()
            ->getArrayResult();

        // Index by contact ID for O(1) lookup
        return array_column($result, 'item_count', 'contact_id');
    }

    /**
     * Get all items linked to multiple contacts in a single query.
     * Eliminates N+1 pattern during email token replacement.
     *
     * @param CustomObject $customObject
     * @param array<int> $contactIds
     * @return array<int, array<CustomItem>> Array indexed by contact ID
     */
    public function getItemsLinkedToContacts(CustomObject $customObject, array $contactIds): array
    {
        if (empty($contactIds)) {
            return [];
        }

        $qb = $this->createQueryBuilder('ci')
            ->select('ci', 'xref')
            ->join('ci.contactReferences', 'xref')
            ->where('ci.customObject = :object')
            ->andWhere('xref.contact IN (:contactIds)')
            ->setParameter('object', $customObject)
            ->setParameter('contactIds', $contactIds);

        $results = $qb->getQuery()->getResult();

        // Index by contact ID
        $indexed = [];
        foreach ($results as $item) {
            foreach ($item->getContactReferences() as $ref) {
                $contactId = $ref->getContact()->getId();
                if (in_array($contactId, $contactIds)) {
                    $indexed[$contactId][] = $item;
                }
            }
        }

        return $indexed;
    }

    /**
     * @return int|mixed|string
     */
    public function getCustomItemsRelatedToProvidedCustomObject(int $customObjectId, int $limit, int $offset)
    {
        return $this->createQueryBuilder('mautic_custom_item')
            ->select('mautic_custom_item')
            ->where('mautic_custom_item.customObject = :customObjectId')
            ->setParameter('customObjectId', $customObjectId)
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    /**
     * Check for unique hash collision with pessimistic locking.
     *
     * Prevents race condition where concurrent saves could create duplicate
     * records with the same unique identifier field values.
     *
     * @param string $uniqueHash The unique hash to check
     * @param int|null $excludeItemId Optional item ID to exclude from check (for updates)
     * @throws DuplicateUniqueHashException If another item with this hash already exists
     */
    public function ensureUniqueHashNotExists(string $uniqueHash, ?int $excludeItemId = null): void
    {
        $qb = $this->createQueryBuilder('ci');
        $qb->select('ci.id')
           ->where('ci.uniqueHash = :hash')
           ->setParameter('hash', $uniqueHash)
           ->setMaxResults(1);
        
        if ($excludeItemId !== null) {
            $qb->andWhere('ci.id != :excludeId')
               ->setParameter('excludeId', $excludeItemId);
        }
        
        // Use PESSIMISTIC_WRITE lock to prevent concurrent duplicates
        $query = $qb->getQuery();
        $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        
        $result = $query->getOneOrNullResult();
        
        if ($result !== null) {
            throw new DuplicateUniqueHashException(
                "Custom item with unique hash '{$uniqueHash}' already exists (ID: {$result->getId()})"
            );
        }
    }
}
