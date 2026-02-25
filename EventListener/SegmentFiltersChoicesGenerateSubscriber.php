<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\EventListener;

use Doctrine\Common\Collections\Criteria;
use Mautic\LeadBundle\Entity\OperatorListTrait;
use Mautic\LeadBundle\Event\LeadListFiltersChoicesEvent;
use Mautic\LeadBundle\LeadEvents;
use Mautic\LeadBundle\Provider\TypeOperatorProviderInterface;
use MauticPlugin\CustomObjectsBundle\CustomFieldType\HiddenType;
use MauticPlugin\CustomObjectsBundle\Entity\CustomField;
use MauticPlugin\CustomObjectsBundle\Entity\CustomObject;
use MauticPlugin\CustomObjectsBundle\Provider\ConfigProvider;
use MauticPlugin\CustomObjectsBundle\Provider\CustomFieldTypeProvider;
use MauticPlugin\CustomObjectsBundle\Repository\CustomObjectRepository;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class SegmentFiltersChoicesGenerateSubscriber implements EventSubscriberInterface
{
    use OperatorListTrait;

    /**
     * @var CustomObjectRepository
     */
    private $customObjectRepository;

    /**
     * @var TranslatorInterface
     */
    private $translator;

    /**
     * @var ConfigProvider
     */
    private $configProvider;

    /**
     * @var CustomFieldTypeProvider
     */
    private $fieldTypeProvider;

    private TypeOperatorProviderInterface $typeOperatorProvider;

    public function __construct(
        CustomObjectRepository $customObjectRepository,
        TranslatorInterface $translator,
        ConfigProvider $configProvider,
        CustomFieldTypeProvider $fieldTypeProvider,
        TypeOperatorProviderInterface $typeOperatorProvider
    ) {
        $this->customObjectRepository  = $customObjectRepository;
        $this->translator              = $translator;
        $this->configProvider          = $configProvider;
        $this->fieldTypeProvider       = $fieldTypeProvider;
        $this->typeOperatorProvider    = $typeOperatorProvider;
    }

    /**
     * @return mixed[]
     */
    public static function getSubscribedEvents(): array
    {
        return [LeadEvents::LIST_FILTERS_CHOICES_ON_GENERATE => 'onGenerateSegmentFilters'];
    }

    public function onGenerateSegmentFilters(LeadListFiltersChoicesEvent $event): void
    {
        if (!$this->configProvider->pluginIsEnabled()) {
            return;
        }

        $fieldTypes = $this->fieldTypeProvider->getKeyTypeMapping();

        // Use eager loading to eliminate N+1 query pattern (PERF-008)
        $customObjects = $this->customObjectRepository->findAllWithFieldsAndOptions();

        /** @var CustomObject $customObject */
        foreach ($customObjects as $customObject) {
            $event->addChoice(
                'custom_object',
                'cmo_'.$customObject->getId(),
                [
                    'label'      => $customObject->getName().' '.$this->translator->trans('custom.item.name.label'),
                    'properties' => ['type' => 'text'],
                    'operators'  => $this->typeOperatorProvider->getOperatorsForFieldType('text'),
                    'object'     => $customObject->getId(),
                ]
            );

            /** @var CustomField $customField */
            foreach ($customObject->getCustomFields() as $customField) {
                if ($customField->getType() === $fieldTypes[HiddenType::NAME]) {
                    // We don't want to show hidden types in filter list
                    continue;
                }

                if (method_exists($this->typeOperatorProvider, 'getContext') &&
                    'segment' === $this->typeOperatorProvider->getContext() &&
                    method_exists($customField->getTypeObject(), 'getOperatorsForSegment')
                ) {
                    $allowedOperators = $customField->getTypeObject()->getOperatorsForSegment();
                } else {
                    $allowedOperators = $customField->getTypeObject()->getOperators();
                }

                $typeOperators = $this->typeOperatorProvider->getOperatorsForFieldType($customField->getType());
                $availableOperators = array_flip($typeOperators);
                $operators = array_intersect_key($availableOperators, $allowedOperators);
                $operators = array_flip($operators);

                $event->addChoice(
                    'custom_object',
                    'cmf_'.$customField->getId(),
                    [
                        'label'      => $customField->getCustomObject()->getName().' : '.$customField->getLabel(),
                        'properties' => $this->getFieldProperties($customField),
                        'operators'  => $operators,
                        'object'     => $customField->getId(),
                    ]
                );
            }
        }
    }

    /**
     * @return mixed[]
     */
    private function getFieldProperties(CustomField $customField): array
    {
        $type = $customField->isChoiceType() ? 'select' : $customField->getType();

        $properties = ['type' => $type];

        if ($customField->isChoiceType()) {
            $properties['list'] = $customField->getChoices();
        }

        return $properties;
    }
}
