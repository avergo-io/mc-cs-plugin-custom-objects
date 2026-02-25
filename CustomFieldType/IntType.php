<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\CustomFieldType;

use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomFieldValueInt;
use MauticPlugin\CustomObjectsBundle\Entity\CustomFieldValueInterface;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField\Params;

class IntType extends AbstractCustomFieldType
{
    /**
     * @var string
     */
    public const NAME = 'custom.field.type.int';

    public const TABLE_NAME = 'custom_field_value_int';

    /**
     * @var string
     */
    protected $key = 'int';

    public function getSymfonyFormFieldType(): string
    {
        return \Symfony\Component\Form\Extension\Core\Type\NumberType::class;
    }

    public function getEntityClass(): string
    {
        return CustomFieldValueInt::class;
    }

    /**
     * @param mixed|null $value
     */
    public function createValueEntity(CustomField $customField, CustomItem $customItem, $value = null): CustomFieldValueInterface
    {
        return new CustomFieldValueInt($customField, $customItem, (int) $value);
    }

    /**
     * Remove operators that are supported only by segment filters.
     *
     * @return string[]
     */
    public function getOperatorOptions(): array
    {
        $options = parent::getOperatorOptions();

        unset($options['between'], $options['!between']);

        return $options;
    }

    /**
     * @return mixed[]
     */
    public function getOperators(): array
    {
        $allOperators     = parent::getOperators();
        $allowedOperators = array_flip(['=', '!=', 'gt', 'gte', 'lt', 'lte', 'empty', '!empty', 'between', '!between']);

        return array_intersect_key($allOperators, $allowedOperators);
    }

    /**
     * {@inheritdoc}
     */
    public function valueToString(CustomFieldValueInterface $fieldValue): string
    {
        $value  = $fieldValue->getValue();
        $params = $fieldValue->getCustomField()->getParams();

        if (null === $params->getNumberFormat()) {
            return (string) $value;
        }

        $decimals = $params->getDecimalPlaces() ?? 0;

        switch ($params->getNumberFormat()) {
            case 'currency':
                $symbol = htmlspecialchars($params->getCurrencySymbol() ?? '$', ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return $symbol.number_format((float) $value, $decimals);

            case 'percentage':
                return number_format((float) $value, $decimals).'%';

            case 'decimal':
                $prefix = $params->getPrefix() ? htmlspecialchars($params->getPrefix(), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
                $suffix = $params->getSuffix() ? htmlspecialchars($params->getSuffix(), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';

                return $prefix.number_format((float) $value, $decimals).$suffix;
        }

        return (string) $value;
    }
}
