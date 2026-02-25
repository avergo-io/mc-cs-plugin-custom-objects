<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use Doctrine\DBAL\Connection;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Psr\Log\LoggerInterface;

class QueryTimeoutHelper
{
    private CoreParametersHelper $coreParams;
    private LoggerInterface $logger;
    
    public function __construct(
        CoreParametersHelper $coreParams,
        LoggerInterface $logger
    ) {
        $this->coreParams = $coreParams;
        $this->logger = $logger;
    }
    
    /**
     * Set query timeout for the current connection.
     */
    public function setQueryTimeout(Connection $connection): void
    {
        $timeout = $this->coreParams->get(
            'custom_objects.query.max_execution_time',
            30000
        );
        
        try {
            // MySQL 5.7.8+ / MariaDB 10.1.1+
            $connection->executeStatement("SET SESSION max_execution_time = ?", [$timeout]);
        } catch (\Exception $e) {
            $this->logger->warning('Failed to set query timeout', [
                'error' => $e->getMessage(),
            ]);
        }
    }
    
    /**
     * Execute query with timeout protection.
     *
     * @return mixed Query result
     * @throws \Doctrine\DBAL\Exception\DriverException On timeout
     */
    public function executeWithTimeout(Connection $connection, string $sql, array $params = [])
    {
        $this->setQueryTimeout($connection);
        
        try {
            return $connection->executeQuery($sql, $params);
        } catch (\Doctrine\DBAL\Exception\DriverException $e) {
            // Check if timeout (error code 3024)
            if (str_contains($e->getMessage(), 'max_execution_time')) {
                $this->logger->error('Query exceeded timeout', [
                    'sql' => $sql,
                    'timeout' => $this->coreParams->get('custom_objects.query.max_execution_time'),
                ]);
            }
            throw $e;
        }
    }
}
