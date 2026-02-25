<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use Doctrine\Common\Collections\ArrayCollection;
use MauticPlugin\CustomObjectsBundle\Contract\TokenParserInterface;
use MauticPlugin\CustomObjectsBundle\DTO\Token;
use MauticPlugin\CustomObjectsBundle\Exception\InvalidArgumentException;

class TokenParser implements TokenParserInterface
{
    public const TOKEN = '{custom-object=(.*?)}';
    
    // Whitelist of allowed order directions
    private const ALLOWED_ORDER_VALUES = ['latest', 'oldest', 'asc', 'desc', 'random', 'alpha-asc', 'alpha-desc'];
    
    // Max token length to prevent ReDoS
    private const MAX_TOKEN_LENGTH = 500;
    
    // Max content length for parsing
    private const MAX_CONTENT_LENGTH = 100000;
    
    // Allowed format names — must match TokenFormatter::FORMATS keys
    private const ALLOWED_FORMATS = ['default', 'or-list', 'and-list', 'bullet-list', 'ordered-list', 'table'];

    // Allowed hide_if values
    private const ALLOWED_HIDE_IF = ['empty', 'not_empty'];

    public function findTokens(string $content): ArrayCollection
    {
        $tokens = new ArrayCollection();
        
        // Limit content length to prevent ReDoS
        if (strlen($content) > self::MAX_CONTENT_LENGTH) {
            throw new InvalidArgumentException('Content too large for token parsing');
        }

        preg_match_all('/'.self::TOKEN.'/', $content, $matches);

        if (empty($matches[1])) {
            return $tokens;
        }

        foreach ($matches[1] as $key => $tokenDataRaw) {
            // Prevent excessively long tokens
            if (strlen($tokenDataRaw) > self::MAX_TOKEN_LENGTH) {
                continue;
            }
            
            $token = new Token($matches[0][$key]);
            $parts = $this->getPartsDividedByPipe($tokenDataRaw);

            try {
                $this->extractAliases($parts[0], $token);
            } catch (\LengthException $e) {
                // Invalid token, pretend like we did not see it.
                continue;
            }

            foreach ($parts as $part) {
                $options = $this->trimArrayElements(explode('=', $part));

                if (2 !== count($options)) {
                    continue;
                }

                $keyword = $options[0];
                $value   = $options[1];

                try {
                    $this->applyTokenOption($token, $keyword, $value);
                } catch (InvalidArgumentException $e) {
                    // Skip invalid options
                    continue;
                }
            }

            $tokens->set($token->getToken(), $token);
        }

        return $tokens;
    }
    
    /**
     * Apply token option with validation.
     */
    private function applyTokenOption(Token $token, string $keyword, string $value): void
    {
        switch ($keyword) {
            case 'limit':
                $limit = (int) $value;
                if ($limit < 1 || $limit > 1000) {
                    throw new InvalidArgumentException('Limit must be between 1 and 1000');
                }
                $token->setLimit($limit);
                break;
                
            case 'order':
                $normalizedOrder = strtolower($value);
                if (!in_array($normalizedOrder, self::ALLOWED_ORDER_VALUES, true)) {
                    throw new InvalidArgumentException(sprintf(
                        'Invalid order value "%s". Allowed: %s',
                        $value,
                        implode(', ', self::ALLOWED_ORDER_VALUES)
                    ));
                }
                $token->setOrder($normalizedOrder);
                break;
                
            case 'where':
                // Accept segment-filter or field:operator:value format
                // Also supports AND (comma) and OR (||) multi-conditions
                if ($value === 'segment-filter') {
                    $token->setWhere($value);
                } elseif (preg_match('/^[a-zA-Z0-9_]+:(eq|neq|gt|gte|lt|lte|like|in):/', $value)) {
                    $token->setWhere($value);
                } else {
                    throw new InvalidArgumentException(
                        'Where must be "segment-filter" or "field:operator:value" format'
                    );
                }
                break;
                
            case 'default':
                // Escape HTML entities to prevent XSS
                $token->setDefaultValue(htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                break;
                
            case 'format':
                $normalizedFormat = strtolower($value);
                if (!in_array($normalizedFormat, self::ALLOWED_FORMATS, true)) {
                    throw new InvalidArgumentException(sprintf(
                        'Invalid format value "%s". Allowed: %s',
                        $value,
                        implode(', ', self::ALLOWED_FORMATS)
                    ));
                }
                $token->setFormat($normalizedFormat);
                break;

            case 'hide_if':
                $normalizedHideIf = strtolower($value);
                if (!in_array($normalizedHideIf, self::ALLOWED_HIDE_IF, true)) {
                    throw new InvalidArgumentException(sprintf(
                        'Invalid hide_if value "%s". Allowed: %s',
                        $value,
                        implode(', ', self::ALLOWED_HIDE_IF)
                    ));
                }
                $token->setHideIf($normalizedHideIf);
                break;
        }
    }

    public function buildTokenWithDefaultOptions(string $customObjectAlias, string $customFieldAlias): string
    {
        return "{custom-object={$customObjectAlias}:{$customFieldAlias} | where=segment-filter | order=latest | limit=1 | default= | format=default}";
    }

    public function buildTokenLabel(string $customObjectName, string $customFieldLabel): string
    {
        return "{$customObjectName}: {$customFieldLabel}";
    }

    private function extractAliases(string $firstPart, Token $token): Token
    {
        $aliases = $this->trimArrayElements(explode(':', $firstPart));

        if (2 !== count($aliases)) {
            throw new \LengthException("There must be custom object alias and custom field alias separated by colon. {$firstPart} provided.");
        }

        $token->setCustomObjectAlias($aliases[0]);

        // Handle comma-separated field aliases (multi-field tokens)
        $fieldPart = $aliases[1];
        if (str_contains($fieldPart, ',')) {
            $fieldAliases = array_values(array_filter(
                $this->trimArrayElements(explode(',', $fieldPart)),
                fn (string $alias) => '' !== $alias
            ));
            if (empty($fieldAliases)) {
                throw new \LengthException("No valid field aliases found in {$firstPart}.");
            }
            $token->setCustomFieldAliases($fieldAliases);
            $token->setCustomFieldAlias($fieldAliases[0]); // First field for backwards compat
        } else {
            $token->setCustomFieldAlias($fieldPart);
            $token->setCustomFieldAliases([$fieldPart]);
        }

        return $token;
    }

    /**
     * @return string[]
     */
    private function getPartsDividedByPipe(string $tokenDataRaw): array
    {
        // Protect || (OR separator in where clauses) from being split as |
        $placeholder = "\x00OR\x00";
        $protected = str_replace('||', $placeholder, $tokenDataRaw);
        $parts = $this->trimArrayElements(explode('|', $protected));

        // Restore || in all parts
        return array_map(fn (string $part) => str_replace($placeholder, '||', $part), $parts);
    }

    /**
     * @param string[] $array
     *
     * @return string[]
     */
    private function trimArrayElements(array $array): array
    {
        return array_map(
            function ($part) {
                return trim($part);
            },
            $array
        );
    }
}
