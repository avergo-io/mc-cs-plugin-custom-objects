<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Event;

use Symfony\Contracts\EventDispatcher\Event;

class CustomObjectListFormatEvent extends Event
{
    /**
     * @var array
     */
    private $customObjectValues;

    /**
     * @var string
     */
    private $format;

    /**
     * @var string
     */
    private $formattedString = '';

    /**
     * @var bool
     */
    private $hasBeenFormatted = false;

    /**
     * @var array<int, array<string, string>>
     */
    private array $structuredData = [];

    /**
     * @var array<string, string>
     */
    private array $fieldLabels = [];

    public function __construct(array $customObjectValues, string $format = 'default')
    {
        $this->customObjectValues = $customObjectValues;
        $this->format             = $format;
    }

    public function getCustomObjectValues(): array
    {
        return $this->customObjectValues;
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function getFormattedString(): string
    {
        return $this->formattedString;
    }

    public function setFormattedString(string $formattedString): void
    {
        if ('' !== $formattedString) {
            $this->hasBeenFormatted = true;
            $this->formattedString  = $formattedString;
        }
    }

    public function hasBeenFormatted(): bool
    {
        return $this->hasBeenFormatted;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function getStructuredData(): array
    {
        return $this->structuredData;
    }

    /**
     * @param array<int, array<string, string>> $structuredData
     */
    public function setStructuredData(array $structuredData): void
    {
        $this->structuredData = $structuredData;
    }

    /**
     * @return array<string, string>
     */
    public function getFieldLabels(): array
    {
        return $this->fieldLabels;
    }

    /**
     * @param array<string, string> $fieldLabels
     */
    public function setFieldLabels(array $fieldLabels): void
    {
        $this->fieldLabels = $fieldLabels;
    }
}
