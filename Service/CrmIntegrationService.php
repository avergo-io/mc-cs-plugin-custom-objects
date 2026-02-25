<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Psr\Log\LoggerInterface;

/**
 * CRM Integration Service for Custom Objects.
 *
 * Provides data source abstraction for external CRM systems:
 * - Salesforce: Import Salesforce Objects as Custom Object data
 * - HubSpot: Sync HubSpot Custom Objects / Deals / Products
 * - Generic REST: Any REST API that returns JSON arrays
 *
 * Each integration maps CRM fields → Custom Object fields and syncs on schedule.
 */
class CrmIntegrationService
{
    private SecureHttpClient $httpClient;
    private ContentCache $contentCache;
    private LoggerInterface $logger;

    /** @var array<string, array> Integration configurations */
    private array $integrations = [];

    public function __construct(
        SecureHttpClient $httpClient,
        ContentCache $contentCache,
        LoggerInterface $logger
    ) {
        $this->httpClient = $httpClient;
        $this->contentCache = $contentCache;
        $this->logger = $logger;
    }

    /**
     * Register a CRM integration configuration.
     *
     * @param string $name    Integration name (e.g., 'salesforce', 'hubspot')
     * @param array  $config  Configuration: base_url, auth_type, api_key, field_mapping, etc.
     */
    public function registerIntegration(string $name, array $config): void
    {
        $required = ['base_url', 'auth_type'];
        foreach ($required as $key) {
            if (empty($config[$key])) {
                throw new \InvalidArgumentException("CRM integration '{$name}' missing required config: {$key}");
            }
        }

        $this->integrations[$name] = array_merge([
            'name' => $name,
            'auth_type' => 'bearer',       // bearer, basic, api_key
            'api_key' => '',
            'api_secret' => '',
            'field_mapping' => [],          // crm_field => co_field
            'endpoint' => '/api/objects',
            'pagination_type' => 'offset',  // offset, cursor
            'page_size' => 100,
            'cache_ttl' => 3600,
        ], $config);
    }

    /**
     * Fetch records from a CRM integration.
     *
     * @param string $integrationName The registered integration name
     * @param string $objectType      CRM object type (e.g., 'Contact', 'Deal', 'Product')
     * @param array  $filters         Optional filters
     * @param int    $limit           Max records
     *
     * @return array<int, array> Mapped records in Custom Object field format
     */
    public function fetchRecords(string $integrationName, string $objectType, array $filters = [], int $limit = 100): array
    {
        if (!isset($this->integrations[$integrationName])) {
            $this->logger->error('[CRM] Integration not registered: {name}', ['name' => $integrationName]);
            return [];
        }

        $config = $this->integrations[$integrationName];

        // Check cache first
        $cacheKey = ContentCache::buildKey('crm', $integrationName, $objectType, json_encode($filters), (string) $limit);
        $cached = $this->contentCache->get($cacheKey, $config['cache_ttl']);
        if (null !== $cached) {
            $data = json_decode($cached, true);
            if (is_array($data)) {
                return $data;
            }
        }

        try {
            $url = rtrim($config['base_url'], '/') . '/' . ltrim($config['endpoint'], '/');
            $url = str_replace('{object}', urlencode($objectType), $url);

            // Build query parameters
            $queryParams = [];
            if (!empty($filters)) {
                $queryParams['filters'] = json_encode($filters);
            }
            $queryParams['limit'] = $limit;

            if (!empty($queryParams)) {
                $url .= '?' . http_build_query($queryParams);
            }

            // Build auth headers
            $headers = $this->buildAuthHeaders($config);

            $response = $this->httpClient->fetch($url, 15, $headers);

            if (empty($response)) {
                return [];
            }

            $rawData = json_decode($response, true);
            if (!is_array($rawData)) {
                $this->logger->warning('[CRM] Invalid JSON response from {name}', ['name' => $integrationName]);
                return [];
            }

            // Extract records array (handle different API response formats)
            $records = $this->extractRecords($rawData, $integrationName);

            // Apply field mapping
            $mapped = $this->applyFieldMapping($records, $config['field_mapping']);

            // Cache result
            $this->contentCache->set($cacheKey, json_encode($mapped));

            $this->logger->info('[CRM] Fetched {count} records from {name}/{object}', [
                'count' => count($mapped),
                'name' => $integrationName,
                'object' => $objectType,
            ]);

            return $mapped;
        } catch (\Throwable $e) {
            $this->logger->error('[CRM] Fetch failed for {name}: {error}', [
                'name' => $integrationName,
                'error' => $e->getMessage(),
            ]);
            return [];
        }
    }

    /**
     * Get available object types for a CRM integration.
     *
     * @return array<string, array{name: string, fields: array}>
     */
    public function getAvailableObjectTypes(string $integrationName): array
    {
        $types = [];

        switch ($integrationName) {
            case 'salesforce':
                $types = [
                    'Contact' => ['name' => 'Contacts', 'fields' => ['Id', 'Name', 'Email', 'Phone', 'Account.Name']],
                    'Opportunity' => ['name' => 'Opportunities', 'fields' => ['Id', 'Name', 'Amount', 'StageName', 'CloseDate']],
                    'Product2' => ['name' => 'Products', 'fields' => ['Id', 'Name', 'ProductCode', 'Description']],
                    'Account' => ['name' => 'Accounts', 'fields' => ['Id', 'Name', 'Industry', 'AnnualRevenue']],
                ];
                break;

            case 'hubspot':
                $types = [
                    'contacts' => ['name' => 'Contacts', 'fields' => ['vid', 'firstname', 'lastname', 'email', 'company']],
                    'deals' => ['name' => 'Deals', 'fields' => ['dealId', 'dealname', 'amount', 'dealstage', 'closedate']],
                    'products' => ['name' => 'Products', 'fields' => ['id', 'name', 'price', 'description', 'sku']],
                    'companies' => ['name' => 'Companies', 'fields' => ['companyId', 'name', 'domain', 'industry']],
                ];
                break;

            default:
                // For generic REST, try to discover from metadata endpoint
                if (isset($this->integrations[$integrationName])) {
                    $config = $this->integrations[$integrationName];
                    if (!empty($config['object_types'])) {
                        $types = $config['object_types'];
                    }
                }
        }

        return $types;
    }

    /**
     * Get all registered integration names.
     *
     * @return array<string>
     */
    public function getRegisteredIntegrations(): array
    {
        return array_keys($this->integrations);
    }

    /**
     * Build authentication headers based on auth type.
     */
    private function buildAuthHeaders(array $config): array
    {
        $headers = ['Accept' => 'application/json'];

        switch ($config['auth_type']) {
            case 'bearer':
                if (!empty($config['api_key'])) {
                    $headers['Authorization'] = 'Bearer ' . $config['api_key'];
                }
                break;

            case 'basic':
                if (!empty($config['api_key']) && !empty($config['api_secret'])) {
                    $headers['Authorization'] = 'Basic ' . base64_encode($config['api_key'] . ':' . $config['api_secret']);
                }
                break;

            case 'api_key':
                // API key in header
                $headerName = $config['api_key_header'] ?? 'X-API-Key';
                if (!empty($config['api_key'])) {
                    $headers[$headerName] = $config['api_key'];
                }
                break;
        }

        return $headers;
    }

    /**
     * Extract records array from various API response formats.
     */
    private function extractRecords(array $rawData, string $integrationName): array
    {
        // Salesforce format: { "records": [...] }
        if (isset($rawData['records']) && is_array($rawData['records'])) {
            return $rawData['records'];
        }

        // HubSpot format: { "results": [...] }
        if (isset($rawData['results']) && is_array($rawData['results'])) {
            return $rawData['results'];
        }

        // Generic format: { "data": [...] }
        if (isset($rawData['data']) && is_array($rawData['data'])) {
            return $rawData['data'];
        }

        // Array at top level
        if (isset($rawData[0])) {
            return $rawData;
        }

        $this->logger->warning('[CRM] Could not extract records from {name} response', ['name' => $integrationName]);
        return [];
    }

    /**
     * Apply field mapping to transform CRM records into Custom Object format.
     */
    private function applyFieldMapping(array $records, array $fieldMapping): array
    {
        if (empty($fieldMapping)) {
            return $records;
        }

        $mapped = [];
        foreach ($records as $record) {
            $row = [];
            foreach ($fieldMapping as $crmField => $coField) {
                // Support dotted notation for nested fields (e.g., "Account.Name")
                $value = $this->getNestedValue($record, $crmField);
                $row[$coField] = $value;
            }
            $mapped[] = $row;
        }

        return $mapped;
    }

    /**
     * Get a nested value from an array using dot notation.
     */
    private function getNestedValue(array $data, string $key): mixed
    {
        $keys = explode('.', $key);
        $current = $data;

        foreach ($keys as $k) {
            if (!is_array($current) || !isset($current[$k])) {
                return null;
            }
            $current = $current[$k];
        }

        return $current;
    }
}
