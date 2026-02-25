<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Segment\Query\Filter;

use Mautic\LeadBundle\Segment\ContactSegmentFilter;
use Mautic\LeadBundle\Segment\Query\Filter\BaseFilterQueryBuilder;
use Mautic\LeadBundle\Segment\Query\QueryBuilder;
use Mautic\LeadBundle\Segment\RandomParameterName;
use MauticPlugin\CustomObjectsBundle\Exception\CircuitBreakerOpenException;
use MauticPlugin\CustomObjectsBundle\Helper\QueryFilterHelper;
use MauticPlugin\CustomObjectsBundle\Service\CircuitBreaker;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class CustomObjectMergedFilterQueryBuilder extends BaseFilterQueryBuilder
{
    private QueryFilterHelper $queryFilterHelper;
    private CircuitBreaker $circuitBreaker;

    public function __construct(
        RandomParameterName $randomParameterNameService,
        EventDispatcherInterface $dispatcher,
        QueryFilterHelper $queryFilterHelper,
        CircuitBreaker $circuitBreaker
    ) {
        parent::__construct($randomParameterNameService, $dispatcher);
        $this->queryFilterHelper = $queryFilterHelper;
        $this->circuitBreaker = $circuitBreaker;
    }

    public static function getServiceId(): string
    {
        return 'mautic.lead.query.builder.custom_object.merged.value';
    }

    public function applyQuery(QueryBuilder $queryBuilder, ContactSegmentFilter $filter): QueryBuilder
    {
        // Check circuit breaker before executing potentially expensive query
        if (!$this->circuitBreaker->isAvailable('segment_query')) {
            throw new CircuitBreakerOpenException(
                'Segment query circuit breaker is open. Custom object queries temporarily disabled.'
            );
        }
        
        try {
            $result = $this->circuitBreaker->execute(function () use ($queryBuilder, $filter) {
                $leadsTableAlias = $queryBuilder->getTableAlias(MAUTIC_TABLE_PREFIX.'leads');
                $subQuery        = $this->queryFilterHelper->createMergeFilterQuery($filter, $leadsTableAlias);
                
                // Set max execution time at MySQL level
                $connection = $subQuery->getConnection();
                $connection->executeStatement('SET SESSION max_execution_time = 30000'); // 30 seconds
                
                $queryBuilder->addLogic($queryBuilder->expr()->exists($subQuery->getSQL()), $filter->getGlue());
                $queryBuilder->setParameters($subQuery->getParameters(), $subQuery->getParameterTypes());
                
                return $queryBuilder;
            }, 'segment_query');
            
            return $result ?? $queryBuilder; // If circuit open, return unmodified query
            
        } catch (\Exception $e) {
            // Log and re-throw for campaign to handle
            throw $e;
        }
    }
}
