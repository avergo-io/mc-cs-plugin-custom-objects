<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use MauticPlugin\CustomObjectsBundle\Exception\InvalidArgumentException;

/**
 * Parses and resolves block-level conditional tokens:
 *   {custom-object-if=ALIAS:has_items}...{/custom-object-if=ALIAS}
 *   {custom-object-if=ALIAS:no_items}...{/custom-object-if=ALIAS}
 */
class ConditionalBlockParser
{
    private const MAX_CONTENT_LENGTH = 100000;

    /**
     * Pattern matches: {custom-object-if=ALIAS:CONDITION}CONTENT{/custom-object-if=ALIAS}
     * Uses backreference \1 to ensure opening and closing alias match.
     */
    private const PATTERN = '/\{custom-object-if=([a-zA-Z0-9_-]+):(has_items|no_items)\}(.*?)\{\/custom-object-if=\1\}/s';

    /**
     * Process all conditional blocks in the content.
     *
     * @param string $content          Email HTML content
     * @param array  $objectItemCounts Map of alias => item count for this contact
     *
     * @return string Processed content with conditionals resolved
     *
     * @throws InvalidArgumentException
     */
    public function processConditionalBlocks(string $content, array $objectItemCounts): string
    {
        if (strlen($content) > self::MAX_CONTENT_LENGTH) {
            throw new InvalidArgumentException('Content too large for conditional block parsing');
        }

        if (!str_contains($content, '{custom-object-if=')) {
            return $content;
        }

        return (string) preg_replace_callback(
            self::PATTERN,
            function (array $matches) use ($objectItemCounts): string {
                $alias     = $matches[1];
                $condition = $matches[2];
                $innerHtml = $matches[3];
                $count     = $objectItemCounts[$alias] ?? 0;

                if ('has_items' === $condition && $count > 0) {
                    return $innerHtml;
                }

                if ('no_items' === $condition && 0 === $count) {
                    return $innerHtml;
                }

                return '';
            },
            $content
        );
    }

    /**
     * Extract all unique custom object aliases referenced in conditional blocks.
     *
     * @return string[]
     */
    public function extractAliases(string $content): array
    {
        if (!str_contains($content, '{custom-object-if=')) {
            return [];
        }

        preg_match_all('/\{custom-object-if=([a-zA-Z0-9_-]+):(has_items|no_items)\}/', $content, $matches);

        return array_unique($matches[1] ?? []);
    }
}
