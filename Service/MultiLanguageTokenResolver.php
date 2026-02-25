<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

use Doctrine\DBAL\Connection;

/**
 * Multi-language token support.
 *
 * Resolves tokens based on the contact's preferred language.
 * Custom Object fields can have language-specific variants:
 *   - field_alias (default/english)
 *   - field_alias_fr (french)
 *   - field_alias_de (german)
 *   - field_alias_es (spanish)
 *
 * If a localized variant exists and the contact has a preferred_locale,
 * the localized value is returned. Otherwise, falls back to the default field.
 *
 * Usage in tokens:
 *   {custom-object=products:description | locale=auto}  — auto-detect from contact
 *   {custom-object=products:description | locale=fr}     — force French
 */
class MultiLanguageTokenResolver
{
    private Connection $connection;

    public function __construct(Connection $connection)
    {
        $this->connection = $connection;
    }

    /**
     * Resolve the best field alias for the contact's language.
     *
     * @param string $baseAlias   The default field alias (e.g., "description")
     * @param array  $contactData The contact profile fields
     * @param string $locale      Explicit locale override, or "auto"
     * @param array  $availableAliases All field aliases for the custom object
     *
     * @return string The resolved field alias to use
     */
    public function resolveFieldAlias(string $baseAlias, array $contactData, string $locale, array $availableAliases): string
    {
        if ('auto' === $locale || empty($locale)) {
            // Auto-detect from contact's preferred_locale field
            $locale = $contactData['preferred_locale'] ?? '';
            if (empty($locale)) {
                // Try the Mautic language field
                $locale = $contactData['language'] ?? '';
            }
        }

        if (empty($locale)) {
            return $baseAlias;
        }

        // Normalize locale: "fr_FR" → "fr", "de_DE" → "de"
        $lang = strtolower(substr($locale, 0, 2));

        // Check for localized variant: field_alias_fr, field_alias_de, etc.
        $localizedAlias = $baseAlias . '_' . $lang;
        if (in_array($localizedAlias, $availableAliases, true)) {
            return $localizedAlias;
        }

        // No localized variant found — use default
        return $baseAlias;
    }

    /**
     * Get all available field aliases for a custom object.
     */
    public function getAvailableFieldAliases(int $customObjectId): array
    {
        try {
            return $this->connection->executeQuery(
                'SELECT alias FROM custom_field WHERE custom_object_id = :object_id',
                ['object_id' => $customObjectId]
            )->fetchFirstColumn();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Get supported locales based on available field suffixes.
     *
     * @return array<string> e.g., ['en', 'fr', 'de']
     */
    public function getSupportedLocales(int $customObjectId): array
    {
        $aliases = $this->getAvailableFieldAliases($customObjectId);
        $locales = ['en']; // Default is always supported

        $pattern = '#_([a-z]{2})$#';
        foreach ($aliases as $alias) {
            if (preg_match($pattern, $alias, $m)) {
                $locale = $m[1];
                if (!in_array($locale, $locales, true)) {
                    $locales[] = $locale;
                }
            }
        }

        return $locales;
    }
}
