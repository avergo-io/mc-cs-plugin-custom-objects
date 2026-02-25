<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * AI Content Assistant for Custom Objects.
 *
 * Provides intelligent token suggestions and content generation:
 * - Smart token autocomplete based on object/field context
 * - Subject line suggestions using Custom Object data
 * - Content block recommendations based on linked objects
 * - Token syntax validation with fix suggestions
 * - Usage analytics and optimization recommendations
 */
class AiContentAssistant
{
    private Connection $connection;
    private LoggerInterface $logger;

    public function __construct(Connection $connection, LoggerInterface $logger)
    {
        $this->connection = $connection;
        $this->logger = $logger;
    }

    /**
     * Get smart token suggestions based on the current context.
     *
     * @param string $partialToken Partial token being typed
     * @param int|null $contactId  Optional contact for context-aware suggestions
     *
     * @return array<int, array{token: string, label: string, description: string, category: string}>
     */
    public function getSuggestions(string $partialToken, ?int $contactId = null): array
    {
        $suggestions = [];

        try {
            // Get all published custom objects with their fields
            $objects = $this->connection->executeQuery(
                'SELECT co.id, co.alias, co.name_singular, co.name_plural
                 FROM custom_object co
                 WHERE co.is_published = 1
                 ORDER BY co.name_singular'
            )->fetchAllAssociative();

            foreach ($objects as $object) {
                $alias = $object['alias'];
                $name = $object['name_singular'];

                // Get fields for this object
                $fields = $this->connection->executeQuery(
                    'SELECT cf.alias, cf.label, cf.type
                     FROM custom_field cf
                     WHERE cf.custom_object_id = :objectId AND cf.is_published = 1
                     ORDER BY cf.field_order',
                    ['objectId' => $object['id']]
                )->fetchAllAssociative();

                // Basic single-field tokens
                foreach ($fields as $field) {
                    $token = "{custom-object={$alias}:{$field['alias']}}";
                    if (!empty($partialToken) && !str_contains($token, $partialToken)) {
                        continue;
                    }

                    $suggestions[] = [
                        'token' => $token,
                        'label' => "{$name}: {$field['label']}",
                        'description' => "Display the {$field['label']} field from {$object['name_plural']}",
                        'category' => 'single_field',
                        'field_type' => $field['type'],
                    ];
                }

                // Multi-field token
                if (count($fields) > 1) {
                    $fieldAliases = array_column($fields, 'alias');
                    $multiToken = '{custom-object=' . $alias . ':' . implode(',', array_slice($fieldAliases, 0, 3)) . ' | format=table}';
                    $suggestions[] = [
                        'token' => $multiToken,
                        'label' => "{$name}: Multi-field Table",
                        'description' => "Display multiple fields from {$object['name_plural']} as a table",
                        'category' => 'multi_field',
                    ];
                }

                // Content Repeat block suggestion
                $suggestions[] = [
                    'token' => "{custom-object-repeat={$alias} | limit=5}\n  <div>{{item.name}}</div>\n{/custom-object-repeat={$alias}}",
                    'label' => "{$name}: Content Repeat",
                    'description' => "Repeat a visual block for each {$object['name_singular']} record",
                    'category' => 'repeat_block',
                ];

                // Conditional block
                $suggestions[] = [
                    'token' => "{custom-object-if={$alias}:has_items}You have {$object['name_plural']}!{/custom-object-if={$alias}}",
                    'label' => "{$name}: Conditional Block",
                    'description' => "Show content only if contact has {$object['name_plural']}",
                    'category' => 'conditional',
                ];

                // If we have a contact, check their actual linked data
                if (null !== $contactId) {
                    $itemCount = (int) $this->connection->executeQuery(
                        'SELECT COUNT(*) FROM custom_item ci
                         INNER JOIN custom_item_xref_contact xref ON xref.custom_item_id = ci.id
                         WHERE ci.custom_object_id = :objectId AND xref.contact_id = :contactId',
                        ['objectId' => $object['id'], 'contactId' => $contactId]
                    )->fetchOne();

                    if ($itemCount > 0) {
                        // Prioritize objects that have data for this contact
                        foreach ($suggestions as &$s) {
                            if (str_contains($s['token'], $alias)) {
                                $s['relevance'] = 'high';
                                $s['contact_items'] = $itemCount;
                            }
                        }
                        unset($s);
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('[AI Assistant] Failed to get suggestions: {error}', [
                'error' => $e->getMessage(),
            ]);
        }

        // Sort: high relevance first, then by category
        usort($suggestions, function ($a, $b) {
            $aRel = $a['relevance'] ?? 'normal';
            $bRel = $b['relevance'] ?? 'normal';
            if ($aRel !== $bRel) {
                return 'high' === $aRel ? -1 : 1;
            }
            return strcmp($a['category'], $b['category']);
        });

        return $suggestions;
    }

    /**
     * Validate a token and suggest fixes.
     *
     * @return array{valid: bool, issues: array<string>, fixes: array<string>}
     */
    public function validateAndFix(string $token): array
    {
        $issues = [];
        $fixes = [];

        // Check basic syntax
        if (!str_starts_with($token, '{custom-object=') && !str_starts_with($token, '{custom-object-')) {
            $issues[] = 'Token does not start with a recognized prefix';
            $fixes[] = 'Use {custom-object=ALIAS:FIELD} format';
            return ['valid' => false, 'issues' => $issues, 'fixes' => $fixes];
        }

        // Extract alias and field
        if (preg_match('#\{custom-object=([a-zA-Z0-9_-]+):([^|}]+)#', $token, $m)) {
            $alias = $m[1];
            $fieldPart = trim($m[2]);

            // Check if object exists
            $objectId = $this->connection->executeQuery(
                'SELECT id FROM custom_object WHERE alias = :alias',
                ['alias' => $alias]
            )->fetchOne();

            if (false === $objectId) {
                $issues[] = "Custom object '{$alias}' not found";
                // Suggest similar aliases
                $allAliases = $this->connection->executeQuery(
                    'SELECT alias FROM custom_object WHERE is_published = 1'
                )->fetchFirstColumn();
                foreach ($allAliases as $existing) {
                    if (levenshtein($alias, $existing) <= 2) {
                        $fixes[] = "Did you mean '{$existing}'?";
                    }
                }
            } else {
                // Check field exists
                $fields = explode(',', $fieldPart);
                foreach ($fields as $field) {
                    $field = trim($field);
                    if ('name' === $field) {
                        continue; // Built-in
                    }

                    $fieldExists = $this->connection->executeQuery(
                        'SELECT COUNT(*) FROM custom_field WHERE custom_object_id = :objectId AND alias = :alias',
                        ['objectId' => $objectId, 'alias' => $field]
                    )->fetchOne();

                    if (0 === (int) $fieldExists) {
                        $issues[] = "Field '{$field}' not found on object '{$alias}'";
                        $availableFields = $this->connection->executeQuery(
                            'SELECT alias FROM custom_field WHERE custom_object_id = :objectId AND is_published = 1',
                            ['objectId' => $objectId]
                        )->fetchFirstColumn();
                        foreach ($availableFields as $existing) {
                            if (levenshtein($field, $existing) <= 2) {
                                $fixes[] = "Did you mean '{$existing}'?";
                            }
                        }
                    }
                }
            }
        }

        // Check for common mistakes
        if (str_contains($token, '|') && !str_contains($token, ' | ')) {
            $issues[] = 'Pipe separators should have spaces: " | "';
            $fixes[] = str_replace('|', ' | ', $token);
        }

        if (str_contains($token, 'format=') && !preg_match('#format=(default|or-list|and-list|bullet-list|ordered-list|table)#', $token)) {
            $issues[] = 'Invalid format value';
            $fixes[] = 'Valid formats: default, or-list, and-list, bullet-list, ordered-list, table';
        }

        return [
            'valid' => empty($issues),
            'issues' => $issues,
            'fixes' => $fixes,
        ];
    }

    /**
     * Generate subject line variations using Custom Object data.
     *
     * @return array<int, array{subject: string, description: string}>
     */
    public function suggestSubjectLines(string $objectAlias, ?int $contactId = null): array
    {
        $suggestions = [];

        try {
            $object = $this->connection->executeQuery(
                'SELECT name_singular, name_plural FROM custom_object WHERE alias = :alias',
                ['alias' => $objectAlias]
            )->fetchAssociative();

            if (!$object) {
                return [];
            }

            $singular = $object['name_singular'];
            $plural = $object['name_plural'];

            $suggestions[] = [
                'subject' => "Your {$plural} are waiting — check them out!",
                'description' => 'Urgency-driven subject line',
            ];
            $suggestions[] = [
                'subject' => "Here's what's new with your {$plural}",
                'description' => 'Update notification style',
            ];
            $suggestions[] = [
                'subject' => "{custom-object={$objectAlias}:name | limit=1} — special update",
                'description' => 'Personalized with first item name',
            ];
            $suggestions[] = [
                'subject' => "You have new {$plural} to review",
                'description' => 'Action-oriented subject',
            ];
        } catch (\Throwable $e) {
            $this->logger->error('[AI Assistant] Subject line suggestion failed: {error}', [
                'error' => $e->getMessage(),
            ]);
        }

        return $suggestions;
    }

    /**
     * Analyze token usage in email content and provide optimization recommendations.
     *
     * @return array{token_count: int, recommendations: array<string>, performance_score: int}
     */
    public function analyzeContent(string $html): array
    {
        $recommendations = [];
        $tokenCount = 0;

        // Count all token types
        $patterns = [
            'custom-object=' => 0,
            'custom-object-repeat=' => 0,
            'custom-object-if=' => 0,
            'foreach custom-object=' => 0,
            'external-content' => 0,
            'connected-content' => 0,
            'data-feed=' => 0,
            'custom-event=' => 0,
        ];

        foreach ($patterns as $pattern => &$count) {
            $count = substr_count($html, '{' . $pattern);
            $tokenCount += $count;
        }
        unset($count);

        // Performance recommendations
        $score = 100;

        if ($tokenCount > 20) {
            $recommendations[] = "High token count ({$tokenCount}). Consider reducing to under 20 for optimal render speed.";
            $score -= 20;
        }

        if ($patterns['connected-content'] > 3) {
            $recommendations[] = 'More than 3 connected-content tokens will be rate-limited. Maximum 3 allowed.';
            $score -= 15;
        }

        if ($patterns['external-content'] > 5) {
            $recommendations[] = 'Many external content fetches may slow email rendering. Consider using data feeds for static data.';
            $score -= 10;
        }

        if ($patterns['custom-object-repeat='] > 3) {
            $recommendations[] = 'Multiple repeat blocks may generate large emails. Consider consolidating.';
            $score -= 10;
        }

        // Check for missing limit parameters
        if (preg_match_all('#\{custom-object=[^}]+\}#', $html, $matches)) {
            foreach ($matches[0] as $token) {
                if (!str_contains($token, 'limit=')) {
                    $recommendations[] = "Token '{$token}' has no limit. Add ' | limit=N' to prevent unbounded results.";
                    $score -= 5;
                }
            }
        }

        // Check for missing cache on external content
        if (preg_match_all('#\{(external|connected)-content[^}]+\}#', $html, $matches)) {
            foreach ($matches[0] as $token) {
                if (!str_contains($token, 'cache=')) {
                    $recommendations[] = "Token has no cache parameter. Add 'cache=3600' for better performance.";
                    $score -= 5;
                }
            }
        }

        if (empty($recommendations)) {
            $recommendations[] = 'Email content is well-optimized. No issues found.';
        }

        return [
            'token_count' => $tokenCount,
            'token_breakdown' => $patterns,
            'recommendations' => $recommendations,
            'performance_score' => max(0, min(100, $score)),
        ];
    }
}
