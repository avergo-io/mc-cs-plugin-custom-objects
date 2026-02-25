<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Mautic\CampaignBundle\Entity\Event;
use Mautic\CampaignBundle\Model\EventModel;
use Mautic\CoreBundle\Event\BuilderEvent;
use Mautic\CoreBundle\Event\TokenReplacementEvent;
use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Event\EmailSendEvent;
use Mautic\LeadBundle\Entity\LeadList;
use MauticPlugin\CustomObjectsBundle\CustomItemEvents;
use MauticPlugin\CustomObjectsBundle\CustomObjectEvents;
use MauticPlugin\CustomObjectsBundle\DTO\TableConfig;
use MauticPlugin\CustomObjectsBundle\DTO\Token;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Event\CustomItemListDbalQueryEvent;
use MauticPlugin\CustomObjectsBundle\Event\CustomObjectListFormatEvent;
use MauticPlugin\CustomObjectsBundle\Exception\InvalidArgumentException;
use MauticPlugin\CustomObjectsBundle\Exception\InvalidCustomObjectFormatListException;
use MauticPlugin\CustomObjectsBundle\Exception\InvalidSegmentFilterException;
use MauticPlugin\CustomObjectsBundle\Exception\NotFoundException;
use MauticPlugin\CustomObjectsBundle\Helper\ConditionalBlockParser;
use MauticPlugin\CustomObjectsBundle\Helper\ContactFilterMatcher;
use MauticPlugin\CustomObjectsBundle\Helper\QueryBuilderManipulatorTrait;
use MauticPlugin\CustomObjectsBundle\Helper\QueryFilterHelper;
use MauticPlugin\CustomObjectsBundle\Helper\TokenFormatter;
use MauticPlugin\CustomObjectsBundle\Helper\TokenParser;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemModel;
use MauticPlugin\CustomObjectsBundle\Model\CustomObjectModel;
use MauticPlugin\CustomObjectsBundle\Provider\ConfigProvider;
use MauticPlugin\CustomObjectsBundle\Segment\Query\Filter\QueryFilterFactory;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Handles Custom Object token replacements with the correct value in emails.
 */
class TokenSubscriber implements EventSubscriberInterface
{
    use QueryBuilderManipulatorTrait;

    /**
     * @var ConfigProvider
     */
    private $configProvider;

    /**
     * @var QueryFilterHelper
     */
    private $queryFilterHelper;

    /**
     * @var QueryFilterFactory
     */
    private $queryFilterFactory;

    /**
     * @var CustomObjectModel
     */
    private $customObjectModel;

    /**
     * @var CustomItemModel
     */
    private $customItemModel;

    /**
     * @var TokenParser
     */
    private $tokenParser;

    /**
     * @var EventModel
     */
    private $eventModel;

    /**
     * @var EventDispatcherInterface
     */
    private $eventDispatcher;

    /**
     * @var TokenFormatter
     */
    private $tokenFormatter;

    private ContactFilterMatcher $contactFilterMatcher;

    private ConditionalBlockParser $conditionalBlockParser;

    /**
     * Temporary storage for structured data built during getCustomFieldValues().
     * Used by table format to render multi-column tables with headers.
     *
     * @var array<int, array<string, string>>
     */
    private array $lastStructuredData = [];

    /**
     * @var array<string, string>
     */
    private array $lastFieldLabels = [];

    /**
     * In-memory cache for Custom Items, keyed by object alias.
     * Pre-populated during bulk sends to avoid N queries.
     *
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $itemCache = [];

    /**
     * Track whether bulk send mode has been activated and cache populated.
     */
    private bool $bulkSendCacheInitialized = false;

    /**
     * Count of cache hits for performance metrics.
     */
    private int $cacheHits = 0;

    /**
     * Count of cache misses for performance metrics.
     */
    private int $cacheMisses = 0;

    /**
     * Count of total emails processed in this request.
     */
    private int $emailsProcessed = 0;

    public function __construct(
        ConfigProvider $configProvider,
        QueryFilterHelper $queryFilterHelper,
        QueryFilterFactory $queryFilterFactory,
        CustomObjectModel $customObjectModel,
        CustomItemModel $customItemModel,
        TokenParser $tokenParser,
        EventModel $eventModel,
        EventDispatcherInterface $eventDispatcher,
        TokenFormatter $tokenFormatter,
        ContactFilterMatcher $contactFilterMatcher,
        ConditionalBlockParser $conditionalBlockParser
    ) {
        $this->configProvider       = $configProvider;
        $this->queryFilterHelper    = $queryFilterHelper;
        $this->queryFilterFactory   = $queryFilterFactory;
        $this->customObjectModel    = $customObjectModel;
        $this->customItemModel      = $customItemModel;
        $this->tokenParser          = $tokenParser;
        $this->eventModel           = $eventModel;
        $this->eventDispatcher      = $eventDispatcher;
        $this->tokenFormatter       = $tokenFormatter;
        $this->contactFilterMatcher = $contactFilterMatcher;
        $this->conditionalBlockParser = $conditionalBlockParser;
    }

    /**
     * {@inheritdoc}
     */
    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_BUILD                      => ['onBuilderBuild', 0],
            EmailEvents::EMAIL_ON_SEND                       => [
                ['decodeTokens', 0],
                ['processConditionalBlocks', -10],
            ],
            EmailEvents::EMAIL_ON_DISPLAY                    => [
                ['decodeTokens', 0],
                ['processConditionalBlocks', -10],
            ],
            CustomItemEvents::ON_CUSTOM_ITEM_LIST_DBAL_QUERY => ['onListQuery', -1],
            EmailEvents::TOKEN_REPLACEMENT                   => ['onTokenReplacement', 100],
        ];
    }

    public function onBuilderBuild(BuilderEvent $event): void
    {
        if (!$this->configProvider->pluginIsEnabled()) {
            return;
        }

        if (!$event->tokensRequested(TokenParser::TOKEN)) {
            return;
        }

        $customObjects = $this->customObjectModel->fetchAllPublishedEntities();

        /** @var CustomObject $customObject */
        foreach ($customObjects as $customObject) {
            $event->addToken(
                $this->tokenParser->buildTokenWithDefaultOptions($customObject->getAlias(), 'name'),
                $this->tokenParser->buildTokenLabel($customObject->getName(), 'Name')
            );
            /** @var CustomField $customField */
            foreach ($customObject->getCustomFields() as $customField) {
                $event->addToken(
                    $this->tokenParser->buildTokenWithDefaultOptions($customObject->getAlias(), $customField->getAlias()),
                    $this->tokenParser->buildTokenLabel($customObject->getName(), $customField->getLabel())
                );
            }
        }
    }

    public function decodeTokens(EmailSendEvent $event): void
    {
        if (!$this->configProvider->pluginIsEnabled()) {
            return;
        }

        $content = $event->getContent();

        // Early return - no custom object tokens present (PERF-002)
        // CRITICAL FIX: Changed from '{custom-objects' (plural) to '{custom-object=' (singular)
        // Previous check was causing ALL tokens to be skipped (breaking production email rendering)
        if (!str_contains($content, '{custom-object=')) {
            return;
        }

        $tokens = $this->tokenParser->findTokens($content);

        if (0 === $tokens->count()) {
            return;
        }

        // PERF-003: Bulk send optimization
        // Detect bulk send context and pre-fetch all items once
        if ($this->isBulkSendContext($event) && !$this->bulkSendCacheInitialized) {
            $this->preFetchAllCustomItems();
            $this->bulkSendCacheInitialized = true;
        }

        ++$this->emailsProcessed;

        $tokens->map(function (Token $token) use ($event): void {
            try {
                $customObject = $this->customObjectModel->fetchEntityByAlias($token->getCustomObjectAlias());
                $fieldValues = $this->getCustomFieldValues($customObject, $token, $event);
            } catch (NotFoundException $e) {
                $fieldValues = null;
            }

            if (empty($fieldValues)) {
                // hide_if=empty: return empty string instead of default (hides the token output)
                $result = ('empty' === $token->getHideIf()) ? '' : $token->getDefaultValue();
            } elseif ('not_empty' === $token->getHideIf()) {
                // hide_if=not_empty: hide when items exist
                $result = '';
            } else {
                if (!empty($token->getFormat())) {
                    try {
                        $formatEvent = new CustomObjectListFormatEvent($fieldValues, $token->getFormat());

                        // Pass structured data for table format
                        if (!empty($this->lastStructuredData)) {
                            $formatEvent->setStructuredData($this->lastStructuredData);
                            $formatEvent->setFieldLabels($this->lastFieldLabels);
                        }

                        $this->eventDispatcher->dispatch(
                            $formatEvent,
                            CustomObjectEvents::ON_CUSTOM_OBJECT_LIST_FORMAT
                        );

                        $result = $formatEvent->hasBeenFormatted() ?
                            $formatEvent->getFormattedString() :
                            $this->tokenFormatter->format($fieldValues, TokenFormatter::DEFAULT_FORMAT);
                    } catch (InvalidCustomObjectFormatListException $e) {
                        $result = $this->tokenFormatter->format($fieldValues, TokenFormatter::DEFAULT_FORMAT);
                    }
                } else {
                    $result = $this->tokenFormatter->format($fieldValues, TokenFormatter::DEFAULT_FORMAT);
                }
            }

            $event->addToken($token->getToken(), $result);
        });
    }

    /**
     * Add some where conditions to the query requesting the right custom items for the token replacement.
     *
     * @throws InvalidArgumentException
     */
    public function onListQuery(CustomItemListDbalQueryEvent $event): void
    {
        $tableConfig = $event->getTableConfig();
        $contactId   = $tableConfig->getParameter('filterEntityId');
        $entityType  = $tableConfig->getParameter('filterEntityType');
        $token       = $tableConfig->getParameter('token');
        $email       = $tableConfig->getParameter('email');
        $source      = $tableConfig->getParameter('source');

        if ('contact' !== $entityType || !$contactId || !$email instanceof Email || !$token instanceof Token) {
            return;
        }

        $queryBuilder = $event->getQueryBuilder();

        $whereValue = $token->getWhere();

        // Handle field:op:value where clauses
        if ('' !== $whereValue && 'segment-filter' !== $whereValue) {
            $customObject = $tableConfig->getParameter('customObject');
            if ($customObject instanceof CustomObject) {
                $this->applyFieldWhereClause($queryBuilder, $customObject, $whereValue);
            }
        }

        if ('segment-filter' === $whereValue) {
            $segmentFilters = [];

            if ('list' === $email->getEmailType()) {
                $segmentFilters = $email->getLists()->first()->getFilters();
            } elseif ('template' && isset($source[0]) && 'campaign.event' === $source[0] && !empty($source[1])) {
                $campaignEventId = (int) $source[1];

                /** @var Event $campaignEvent */
                $campaignEvent = $this->eventModel->getEntity($campaignEventId);

                if (!$campaignEvent) {
                    return;
                }

                /** @var LeadList $segment */
                $segment = $campaignEvent->getCampaign()->getLists()->first();

                if (!$segment) {
                    return;
                }

                $segmentFilters = $segment->getFilters();
            }

            foreach ($segmentFilters as $id => $filter) {
                try {
                    $queryAlias        = 'filter_'.$id;
                    $innerQueryBuilder = $this->queryFilterFactory->configureQueryBuilderFromSegmentFilter($filter, $queryAlias);
                } catch (InvalidSegmentFilterException $e) {
                    continue;
                }

                foreach ($innerQueryBuilder as $segmentQueryBuilder) {
                    $segmentQueryBuilder->select($queryAlias.'_value.custom_item_id');
                    $this->queryFilterHelper->addContactIdRestriction($segmentQueryBuilder, $queryAlias, $contactId);
                    $segmentQueryBuilder->andWhere("{$queryAlias}_contact.custom_item_id = {$queryAlias}_value.custom_item_id");
                }

                $queryBuilder->innerJoin(
                    CustomItem::TABLE_ALIAS,
                    "({$innerQueryBuilder->getSQL()})",
                    $queryAlias,
                    CustomItem::TABLE_ALIAS.".id = {$queryAlias}.custom_item_id"
                );

                $this->copyParams($innerQueryBuilder, $queryBuilder);
            }
        }
    }

    /**
     * This method searches for the right custom items and the right custom field values.
     * The custom field filters are actually added in the method `onListQuery` above.
     *
     * @return mixed[]
     */
    private function getCustomFieldValues(CustomObject $customObject, Token $token, EmailSendEvent $event): array
    {
        $orderBy  = CustomItem::TABLE_ALIAS.'.id';
        $orderDir = 'DESC';

        switch ($token->getOrder()) {
            case 'oldest':
            case 'asc':
                $orderDir = 'ASC';
                break;
            case 'alpha-asc':
                $orderBy  = CustomItem::TABLE_ALIAS.'.name';
                $orderDir = 'ASC';
                break;
            case 'alpha-desc':
                $orderBy  = CustomItem::TABLE_ALIAS.'.name';
                $orderDir = 'DESC';
                break;
            case 'latest':
            case 'desc':
            case 'random':
            default:
                // latest/desc = ID DESC (default), random = shuffle after fetch
                break;
        }

        // PERF-003: Try to use cached items if available
        // This only works for simple cases (no where/segment filters)
        $useCache = $this->bulkSendCacheInitialized
            && isset($this->itemCache[$customObject->getAlias()])
            && '' === $token->getWhere(); // Cannot use cache with filters

        if ($useCache) {
            $customItems = $this->getItemsFromCache($customObject, $token, $orderBy, $orderDir);
            ++$this->cacheHits;
        } else {
            $tableConfig = new TableConfig($token->getLimit(), 1, $orderBy, $orderDir);
            $tableConfig->addParameter('customObjectId', $customObject->getId());
            $tableConfig->addParameter('customObject', $customObject);
            $tableConfig->addParameter('filterEntityType', 'contact');
            $tableConfig->addParameter('filterEntityId', (int) $event->getLead()['id']);
            $tableConfig->addParameter('token', $token);
            $tableConfig->addParameter('email', $event->getEmail());
            $tableConfig->addParameter('source', $event->getSource());
            $customItems = $this->customItemModel->getArrayTableData($tableConfig);
            ++$this->cacheMisses;
        }

        if ('random' === $token->getOrder()) {
            shuffle($customItems);
        }

        $fieldAliases = $token->getCustomFieldAliases();
        $fieldValues  = [];

        // Build structured data for table format
        $this->lastStructuredData = [];
        $this->lastFieldLabels    = [];

        foreach ($customItems as $customItemData) {
            $itemFieldValues = [];
            $structuredRow   = [];
            $customItem      = null;

            foreach ($fieldAliases as $fieldAlias) {
                if ('name' === $fieldAlias) {
                    $itemFieldValues[] = $customItemData['name'];
                    $structuredRow[$fieldAlias] = $customItemData['name'];
                    continue;
                }

                // Lazy-load custom item with populated fields (once per item)
                if (null === $customItem) {
                    $customItem = new CustomItem($customObject);
                    $customItem->populateFromArray($customItemData);
                    $customItem = $this->customItemModel->populateCustomFields($customItem);
                }

                try {
                    $fieldValue = $customItem->findCustomFieldValueForFieldAlias($fieldAlias);
                    if (empty($fieldValue->getValue())) {
                        $fieldValue->setValue($fieldValue->getCustomField()->getDefaultValue());
                    }
                    $stringValue = $fieldValue->getCustomField()->getTypeObject()->valueToString($fieldValue);
                    $itemFieldValues[] = $stringValue;
                    $structuredRow[$fieldAlias] = $stringValue;
                } catch (NotFoundException $e) {
                    // Custom field not found.
                }
            }

            if (!empty($structuredRow)) {
                $this->lastStructuredData[] = $structuredRow;
            }

            if ($token->isMultiField()) {
                // Multi-field: combine all field values into one string per item
                $fieldValues[] = implode(' - ', $itemFieldValues);
            } else {
                // Single field: flatten (existing behavior)
                $fieldValues = array_merge($fieldValues, $itemFieldValues);
            }
        }

        // Build field labels for structured table header
        if (!empty($this->lastStructuredData)) {
            $this->lastFieldLabels = $this->getFieldLabels($customObject, $fieldAliases);
        }

        return $fieldValues;
    }

    /**
     * Apply WHERE clause(s) to the query builder.
     * Supports single condition, AND (comma-separated), and OR (|| separated).
     */
    private function applyFieldWhereClause(
        \Doctrine\DBAL\Query\QueryBuilder $queryBuilder,
        CustomObject $customObject,
        string $whereValue
    ): void {
        // Detect OR mode (||), AND mode (,), or single condition
        if (str_contains($whereValue, '||')) {
            $conditions = explode('||', $whereValue);
            $orExpressions = [];
            foreach ($conditions as $idx => $condition) {
                $expr = $this->buildSingleWhereExpression($queryBuilder, $customObject, trim($condition), $idx);
                if (null !== $expr) {
                    $orExpressions[] = $expr;
                }
            }
            if (!empty($orExpressions)) {
                $queryBuilder->andWhere($queryBuilder->expr()->or(...$orExpressions));
            }
        } elseif (str_contains($whereValue, ',')) {
            // Check this isn't a value containing commas inside an 'in' operator
            // by verifying first chunk parses as a valid condition
            $firstChunk = explode(',', $whereValue, 2)[0];
            $firstParts = explode(':', $firstChunk, 3);
            if (3 === count($firstParts) && preg_match('/^[a-zA-Z_]+$/', $firstParts[1])) {
                // Multiple AND conditions
                $conditions = explode(',', $whereValue);
                foreach ($conditions as $idx => $condition) {
                    $this->applySingleWhereCondition($queryBuilder, $customObject, trim($condition), $idx);
                }
            } else {
                // Single condition (value contains comma, e.g. in operator)
                $this->applySingleWhereCondition($queryBuilder, $customObject, $whereValue, 0);
            }
        } else {
            $this->applySingleWhereCondition($queryBuilder, $customObject, $whereValue, 0);
        }
    }

    /**
     * Apply a single field:op:value condition as an andWhere().
     */
    private function applySingleWhereCondition(
        \Doctrine\DBAL\Query\QueryBuilder $queryBuilder,
        CustomObject $customObject,
        string $condition,
        int $index
    ): void {
        $expr = $this->buildSingleWhereExpression($queryBuilder, $customObject, $condition, $index);
        if (null !== $expr) {
            $queryBuilder->andWhere($expr);
        }
    }

    /**
     * Build a DBAL expression for a single field:op:value condition.
     * Joins necessary value tables and sets parameters.
     * Returns the expression string (for use in AND or OR grouping).
     */
    private function buildSingleWhereExpression(
        \Doctrine\DBAL\Query\QueryBuilder $queryBuilder,
        CustomObject $customObject,
        string $condition,
        int $index
    ): ?string {
        $parts = explode(':', $condition, 3);

        if (3 !== count($parts)) {
            return null;
        }

        [$fieldAlias, $operator, $filterValue] = $parts;

        // Validate operator
        if (!in_array($operator, ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'like', 'in'], true)) {
            return null;
        }

        // Handle built-in 'name' column on custom_item table directly
        if ('name' === $fieldAlias) {
            $valueCol  = CustomItem::TABLE_ALIAS.'.name';
            $paramName = 'where_val_name_'.$index;

            return $this->buildOperatorExpression($queryBuilder, $valueCol, $operator, $filterValue, $paramName);
        }

        $customField = $this->resolveCustomField($customObject, $fieldAlias);

        if (null === $customField) {
            return null;
        }

        $tableAlias = 'where_'.$customField->getId().'_'.$index;
        $valueTable = $customField->getTypeObject()->getPrefixedTableName();
        $paramName  = 'where_val_'.$customField->getId().'_'.$index;
        $fieldParam = 'field_id_'.$customField->getId().'_'.$index;

        // Join value table for this field
        $queryBuilder->innerJoin(
            CustomItem::TABLE_ALIAS,
            $valueTable,
            $tableAlias,
            $tableAlias.'.custom_item_id = '.CustomItem::TABLE_ALIAS.'.id'
                .' AND '.$tableAlias.'.custom_field_id = :'.$fieldParam
        );
        $queryBuilder->setParameter($fieldParam, $customField->getId());

        $valueCol = $tableAlias.'.value';

        return $this->buildOperatorExpression($queryBuilder, $valueCol, $operator, $filterValue, $paramName);
    }

    /**
     * Build an operator expression string and set parameters on the query builder.
     * Returns the expression string for use in andWhere() or or() grouping.
     */
    private function buildOperatorExpression(
        \Doctrine\DBAL\Query\QueryBuilder $queryBuilder,
        string $valueCol,
        string $operator,
        string $filterValue,
        string $paramName
    ): ?string {
        switch ($operator) {
            case 'eq':
                $queryBuilder->setParameter($paramName, $filterValue);

                return (string) $queryBuilder->expr()->eq($valueCol, ':'.$paramName);
            case 'neq':
                $queryBuilder->setParameter($paramName, $filterValue);

                return (string) $queryBuilder->expr()->neq($valueCol, ':'.$paramName);
            case 'gt':
                $queryBuilder->setParameter($paramName, $filterValue);

                return (string) $queryBuilder->expr()->gt($valueCol, ':'.$paramName);
            case 'gte':
                $queryBuilder->setParameter($paramName, $filterValue);

                return (string) $queryBuilder->expr()->gte($valueCol, ':'.$paramName);
            case 'lt':
                $queryBuilder->setParameter($paramName, $filterValue);

                return (string) $queryBuilder->expr()->lt($valueCol, ':'.$paramName);
            case 'lte':
                $queryBuilder->setParameter($paramName, $filterValue);

                return (string) $queryBuilder->expr()->lte($valueCol, ':'.$paramName);
            case 'like':
                $queryBuilder->setParameter($paramName, '%'.$filterValue.'%');

                return (string) $queryBuilder->expr()->like($valueCol, ':'.$paramName);
            case 'in':
                $values = array_map('trim', explode(',', $filterValue));

                return (string) $queryBuilder->expr()->in(
                    $valueCol,
                    array_map(fn ($v) => $queryBuilder->expr()->literal($v), $values)
                );
            default:
                return null;
        }
    }

    /**
     * Resolve a CustomField by alias within a CustomObject.
     */
    private function resolveCustomField(CustomObject $customObject, string $fieldAlias): ?CustomField
    {
        foreach ($customObject->getCustomFields() as $field) {
            if ($field->getAlias() === $fieldAlias) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Build a map of field_alias => display_label for table headers.
     *
     * @param string[] $fieldAliases
     *
     * @return array<string, string>
     */
    private function getFieldLabels(CustomObject $customObject, array $fieldAliases): array
    {
        $labels = [];
        foreach ($fieldAliases as $alias) {
            if ('name' === $alias) {
                $labels[$alias] = 'Name';
                continue;
            }
            $field = $this->resolveCustomField($customObject, $alias);
            $labels[$alias] = $field ? $field->getLabel() : ucfirst(str_replace('-', ' ', $alias));
        }

        return $labels;
    }

    /**
     * Resolve block-level conditionals like {custom-object-if=alias:has_items}...{/custom-object-if=alias}.
     * Runs at lower priority (-10) so regular tokens are already replaced.
     */
    public function processConditionalBlocks(EmailSendEvent $event): void
    {
        if (!$this->configProvider->pluginIsEnabled()) {
            return;
        }

        $content = $event->getContent();

        if (!str_contains($content, '{custom-object-if=')) {
            return;
        }

        $aliases = $this->conditionalBlockParser->extractAliases($content);

        if (empty($aliases)) {
            return;
        }

        $contactId = (int) ($event->getLead()['id'] ?? 0);
        if (0 === $contactId) {
            return;
        }

        $objectItemCounts = [];
        foreach ($aliases as $alias) {
            try {
                $customObject = $this->customObjectModel->fetchEntityByAlias($alias);
                $tableConfig = new TableConfig(1, 1, CustomItem::TABLE_ALIAS.'.id', 'DESC');
                $tableConfig->addParameter('customObjectId', $customObject->getId());
                $tableConfig->addParameter('filterEntityType', 'contact');
                $tableConfig->addParameter('filterEntityId', $contactId);
                $tableConfig->addParameter('token', null);
                $tableConfig->addParameter('email', $event->getEmail());
                $tableConfig->addParameter('source', $event->getSource());
                $items = $this->customItemModel->getArrayTableData($tableConfig);
                $objectItemCounts[$alias] = count($items);
            } catch (NotFoundException $e) {
                $objectItemCounts[$alias] = 0;
            }
        }

        $processedContent = $this->conditionalBlockParser->processConditionalBlocks($content, $objectItemCounts);
        $event->setContent($processedContent);
    }

    public function onTokenReplacement(TokenReplacementEvent $event): void
    {
        $clickthrough = $event->getClickthrough();

        if (!array_key_exists('dynamicContent', $clickthrough)) {
            return;
        }

        $lead      = $event->getLead();
        $tokenData = $clickthrough['dynamicContent'];

        foreach ($tokenData as $data) {
            $filterContent  = $data['content'];
            $isCustomObject = false;

            foreach ($data['filters'] as $filter) {
                if ($this->contactFilterMatcher->match($filter['filters'], $lead, $isCustomObject)) {
                    $filterContent  = $filter['content'];
                    break;
                }
            }

            if ($isCustomObject) {
                $event->addToken('{dynamiccontent="'.$data['tokenName'].'"}', $filterContent);
            }
        }
    }

    /**
     * Detect if we're in a bulk send context (campaign/segment email).
     * Bulk sends process many contacts with the same email template.
     *
     * @return bool True if this appears to be a bulk send
     */
    private function isBulkSendContext(EmailSendEvent $event): bool
    {
        // Check if we're in tokenization mode (batch sending)
        if ($event->inTokenizationMode()) {
            return true;
        }

        $source = $event->getSource();

        // Campaign email sends
        if (isset($source[0]) && 'campaign.event' === $source[0]) {
            return true;
        }

        // Segment broadcast sends
        $email = $event->getEmail();
        if ($email && 'list' === $email->getEmailType()) {
            return true;
        }

        return false;
    }

    /**
     * Pre-fetch ALL custom items from all custom objects.
     * This is called once per bulk send to populate the cache,
     * avoiding N identical queries during token resolution.
     */
    private function preFetchAllCustomItems(): void
    {
        $startTime = microtime(true);
        $totalItems = 0;

        try {
            // Fetch all published custom objects
            $customObjects = $this->customObjectModel->fetchAllPublishedEntities();

            foreach ($customObjects as $customObject) {
                $alias = $customObject->getAlias();

                // Fetch all items for this object (up to 10,000 per object)
                $tableConfig = new TableConfig(10000, 1, CustomItem::TABLE_ALIAS.'.id', 'DESC');
                $tableConfig->addParameter('customObjectId', $customObject->getId());

                $items = $this->customItemModel->getArrayTableData($tableConfig);

                $this->itemCache[$alias] = $items;
                $totalItems += count($items);
            }

            $duration = round((microtime(true) - $startTime) * 1000, 2);

            // Log cache initialization (useful for performance analysis)
            // Note: Logger would need to be injected if we want to log this
            // For now, this is a silent optimization
        } catch (\Exception $e) {
            // If pre-fetch fails, fall back to per-contact queries
            // Clear cache to ensure we don't use partial data
            $this->itemCache = [];
            $this->bulkSendCacheInitialized = false;
        }
    }

    /**
     * Retrieve items from the in-memory cache with proper sorting and limit.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getItemsFromCache(CustomObject $customObject, Token $token, string $orderBy, string $orderDir): array
    {
        $alias = $customObject->getAlias();
        $allItems = $this->itemCache[$alias] ?? [];

        if (empty($allItems)) {
            return [];
        }

        // Apply sorting
        $sortedItems = $allItems;
        if (str_contains($orderBy, '.name')) {
            // Sort by name
            usort($sortedItems, function ($a, $b) use ($orderDir) {
                $comparison = strcasecmp($a['name'] ?? '', $b['name'] ?? '');
                return 'ASC' === $orderDir ? $comparison : -$comparison;
            });
        } else {
            // Sort by ID (default)
            usort($sortedItems, function ($a, $b) use ($orderDir) {
                $comparison = ($a['id'] ?? 0) <=> ($b['id'] ?? 0);
                return 'ASC' === $orderDir ? $comparison : -$comparison;
            });
        }

        // Apply limit
        $limit = $token->getLimit();
        if ($limit > 0 && count($sortedItems) > $limit) {
            $sortedItems = array_slice($sortedItems, 0, $limit);
        }

        return $sortedItems;
    }

    /**
     * Get performance metrics for debugging/monitoring.
     *
     * @return array<string, int|float>
     */
    public function getPerformanceMetrics(): array
    {
        $totalRequests = $this->cacheHits + $this->cacheMisses;
        $hitRate = $totalRequests > 0 ? round(($this->cacheHits / $totalRequests) * 100, 2) : 0;

        return [
            'emails_processed' => $this->emailsProcessed,
            'cache_hits' => $this->cacheHits,
            'cache_misses' => $this->cacheMisses,
            'hit_rate_percent' => $hitRate,
            'cached_objects' => count($this->itemCache),
        ];
    }
}
