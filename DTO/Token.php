<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\DTO;

/**
 * Data transfer object representing a parsed custom object token.
 *
 * Token syntax:
 *   {custom-object=ALIAS:FIELD | where=FILTER | order=ORDER | limit=N | default=TEXT | format=FMT | hide_if=COND}
 *
 * Examples:
 *   {custom-object=products:name | order=latest | limit=3 | format=or-list}
 *   {custom-object=products:name,price | where=price:gt:100 | format=table}
 *   {custom-object=products:name | where=name:eq:Laptop Pro||price:lt:100 | limit=10}
 *
 * Supported options:
 *   - where:    "segment-filter" or "field:op:value" (ops: eq,neq,gt,gte,lt,lte,like,in)
 *              AND: comma-separated, OR: || separated
 *   - order:    latest, oldest, asc, desc, random, alpha-asc, alpha-desc
 *   - limit:    1-1000 (default: 1)
 *   - default:  Fallback text when no items found
 *   - format:   default, or-list, and-list, bullet-list, ordered-list, table
 *   - hide_if:  empty, not_empty — conditionally hide the entire block
 */
class Token
{
    /**
     * @var string
     */
    private $token;

    /**
     * @var int
     */
    private $limit = 1;

    /**
     * @var string
     */
    private $where = '';

    /**
     * @var string
     */
    private $order = 'latest';

    /**
     * @var string
     */
    private $defaultValue = '';

    /**
     * @var string
     */
    private $format = '';

    /**
     * @var string
     */
    private $customFieldAlias = '';

    /**
     * @var string[]
     */
    private array $customFieldAliases = [];

    /**
     * @var string
     */
    private $customObjectAlias = '';

    private string $hideIf = '';

    /**
     * @param string $token The full token string including braces, e.g. "{custom-object=products:name | limit=3}".
     */
    public function __construct(string $token)
    {
        $this->token = $token;
    }

    /**
     * @param string $defaultValue Fallback text rendered when no matching items are found (HTML-escaped).
     */
    public function setDefaultValue(string $defaultValue): void
    {
        $this->defaultValue = $defaultValue;
    }

    public function getDefaultValue(): string
    {
        return $this->defaultValue;
    }

    /**
     * @return string Sort order: latest, oldest, asc, desc, random, alpha-asc, alpha-desc.
     */
    public function getOrder(): string
    {
        return $this->order;
    }

    /**
     * @param string $order Sort order (validated by TokenParser against ALLOWED_ORDER_VALUES).
     */
    public function setOrder(string $order): void
    {
        $this->order = $order;
    }

    /**
     * @return string Where clause: "segment-filter" or "field:op:value" format.
     *                Supports AND (comma) and OR (||) multi-conditions.
     */
    public function getWhere(): string
    {
        return $this->where;
    }

    /**
     * @param string $where Where clause (validated by TokenParser).
     */
    public function setWhere(string $where): void
    {
        $this->where = $where;
    }

    /**
     * @return string Output format: default, or-list, and-list, bullet-list, ordered-list, table.
     */
    public function getFormat(): string
    {
        return $this->format;
    }

    /**
     * @param string $format Output format (validated by TokenParser against ALLOWED_FORMATS).
     */
    public function setFormat(string $format): void
    {
        $this->format = $format;
    }

    /**
     * @return int Maximum number of items to render (1-1000, default 1).
     */
    public function getLimit(): int
    {
        return $this->limit;
    }

    /**
     * @param int $limit Maximum items (validated by TokenParser: 1-1000).
     */
    public function setLimit(int $limit): void
    {
        $this->limit = $limit;
    }

    /**
     * @return string The original full token string including braces.
     */
    public function getToken(): string
    {
        return $this->token;
    }

    /**
     * @return string The primary custom field alias (first field for multi-field tokens).
     */
    public function getCustomFieldAlias(): string
    {
        return $this->customFieldAlias;
    }

    /**
     * @param string $customFieldAlias The primary custom field alias.
     */
    public function setCustomFieldAlias(string $customFieldAlias): void
    {
        $this->customFieldAlias = $customFieldAlias;
    }

    /**
     * @return string[]
     */
    public function getCustomFieldAliases(): array
    {
        return $this->customFieldAliases;
    }

    /**
     * @param string[] $aliases
     */
    public function setCustomFieldAliases(array $aliases): void
    {
        $this->customFieldAliases = $aliases;
    }

    /**
     * @return bool True if this token references multiple fields (comma-separated).
     */
    public function isMultiField(): bool
    {
        return count($this->customFieldAliases) > 1;
    }

    /**
     * @return string The custom object alias (e.g. "products").
     */
    public function getCustomObjectAlias(): string
    {
        return $this->customObjectAlias;
    }

    /**
     * @param string $customObjectAlias The custom object alias.
     */
    public function setCustomObjectAlias(string $customObjectAlias): void
    {
        $this->customObjectAlias = $customObjectAlias;
    }

    /**
     * @return string Conditional hide rule: "empty" or "not_empty".
     */
    public function getHideIf(): string
    {
        return $this->hideIf;
    }

    /**
     * @param string $hideIf Conditional hide rule (validated by TokenParser against ALLOWED_HIDE_IF).
     */
    public function setHideIf(string $hideIf): void
    {
        $this->hideIf = $hideIf;
    }
}
