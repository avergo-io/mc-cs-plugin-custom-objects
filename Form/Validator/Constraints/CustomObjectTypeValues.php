<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Form\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

class CustomObjectTypeValues extends Constraint
{
    public $missingMasterObject = "Objects of type 'Relationship' must select a master object.";

    public function validatedBy(): string
    {
        return CustomObjectTypeValuesValidator::class;
    }

    public function getTargets(): array|string
    {
        return self::CLASS_CONSTRAINT;
    }
}
