<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Repository;

use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;

trait DbalQueryTrait
{
    /**
     * Execute SELECT query and return Result (Doctrine DBAL 3.x compatible).
     *
     * In DBAL 3.x, QueryBuilder::executeQuery() returns Result instead of Statement.
     *
     * @throws \Doctrine\DBAL\Exception
     */
    private function executeSelect(QueryBuilder $queryBuilder): Result
    {
        return $queryBuilder->executeQuery();
    }
}
