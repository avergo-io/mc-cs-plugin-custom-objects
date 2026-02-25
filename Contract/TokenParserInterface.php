<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Contract;

use Doctrine\Common\Collections\ArrayCollection;

/**
 * Interface for parsing custom object tokens in content.
 */
interface TokenParserInterface
{
    /**
     * Find and parse all custom object tokens in the given content.
     *
     * @param string $content The content to search for tokens
     *
     * @return ArrayCollection Collection of Token objects
     */
    public function findTokens(string $content): ArrayCollection;

    /**
     * Build a token string with default options.
     *
     * @param string $customObjectAlias The custom object alias
     * @param string $customFieldAlias  The custom field alias
     *
     * @return string The formatted token string
     */
    public function buildTokenWithDefaultOptions(string $customObjectAlias, string $customFieldAlias): string;

    /**
     * Build a human-readable label for a token.
     *
     * @param string $customObjectName The custom object name
     * @param string $customFieldLabel The custom field label
     *
     * @return string The formatted label
     */
    public function buildTokenLabel(string $customObjectName, string $customFieldLabel): string;
}
