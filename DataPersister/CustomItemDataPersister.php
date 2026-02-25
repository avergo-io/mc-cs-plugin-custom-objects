<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


namespace MauticPlugin\CustomObjectsBundle\DataPersister;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\State\ProcessorInterface;
use MauticPlugin\CustomObjectsBundle\Entity\CustomItem;
use MauticPlugin\CustomObjectsBundle\Model\CustomItemModel;

final class CustomItemDataPersister implements ProcessorInterface
{
    private CustomItemModel $customItemModel;

    public function __construct(CustomItemModel $customItemModel)
    {
        $this->customItemModel = $customItemModel;
    }

    /**
     * @param CustomItem $data
     * @param Operation $operation
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return CustomItem|void
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = [])
    {
        \assert($data instanceof CustomItem);

        if ($operation instanceof DeleteOperationInterface) {
            $this->customItemModel->delete($data);
            return;
        }

        // Set flag if this is a PATCH request to avoid setting default values
        if ($operation instanceof Patch) {
            $data->setIsPatchRequest(true);
        }

        $this->customItemModel->save($data);

        return $data;
    }
}
