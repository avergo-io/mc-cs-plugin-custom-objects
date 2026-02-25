<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Entity\CustomField;

/**
 * Value object handling `custom_field.params` column content stored in JSON.
 */
class Params
{
    /**
     * @var string|null
     */
    private $placeholder;

    /**
     * Number display format: null, 'currency', 'percentage', 'decimal'.
     */
    private ?string $numberFormat = null;

    /**
     * Currency symbol (e.g., '$', '€', '£').
     */
    private ?string $currencySymbol = null;

    /**
     * Number of decimal places for number formatting.
     */
    private ?int $decimalPlaces = null;

    /**
     * Prefix to prepend to formatted value.
     */
    private ?string $prefix = null;

    /**
     * Suffix to append to formatted value.
     */
    private ?string $suffix = null;

    /**
     * Date display format (PHP date format string, e.g., 'M j, Y').
     */
    private ?string $dateFormat = null;

    /**
     * @param mixed[] $params
     */
    public function __construct(array $params = [])
    {
        foreach ($params as $key => $value) {
            $this->{$key} = $value;
        }
    }

    /**
     * Used as data source for json serialization.
     *
     * @return mixed[]
     */
    public function __toArray(): array
    {
        $return = [
            'placeholder'    => $this->placeholder,
            'numberFormat'   => $this->numberFormat,
            'currencySymbol' => $this->currencySymbol,
            'decimalPlaces'  => $this->decimalPlaces,
            'prefix'         => $this->prefix,
            'suffix'         => $this->suffix,
            'dateFormat'     => $this->dateFormat,
        ];

        // Remove null and false values as they are default
        return array_filter($return);
    }

    public function getPlaceholder(): ?string
    {
        return $this->placeholder;
    }

    public function setPlaceholder(?string $placeholder): void
    {
        $this->placeholder = $placeholder;
    }

    public function getNumberFormat(): ?string
    {
        return $this->numberFormat;
    }

    public function setNumberFormat(?string $numberFormat): void
    {
        $this->numberFormat = $numberFormat;
    }

    public function getCurrencySymbol(): ?string
    {
        return $this->currencySymbol;
    }

    public function setCurrencySymbol(?string $currencySymbol): void
    {
        $this->currencySymbol = $currencySymbol;
    }

    public function getDecimalPlaces(): ?int
    {
        return $this->decimalPlaces;
    }

    public function setDecimalPlaces(?int $decimalPlaces): void
    {
        $this->decimalPlaces = $decimalPlaces;
    }

    public function getPrefix(): ?string
    {
        return $this->prefix;
    }

    public function setPrefix(?string $prefix): void
    {
        $this->prefix = $prefix;
    }

    public function getSuffix(): ?string
    {
        return $this->suffix;
    }

    public function setSuffix(?string $suffix): void
    {
        $this->suffix = $suffix;
    }

    public function getDateFormat(): ?string
    {
        return $this->dateFormat;
    }

    public function setDateFormat(?string $dateFormat): void
    {
        $this->dateFormat = $dateFormat;
    }

    /**
     * Validate that a date format string contains only safe characters.
     */
    public static function isValidDateFormat(string $format): bool
    {
        return (bool) preg_match('/^[YymdMDjnGgHisAa\/\-\.\:, FltSwNWoLUeOPTZ]+$/', $format);
    }
}
