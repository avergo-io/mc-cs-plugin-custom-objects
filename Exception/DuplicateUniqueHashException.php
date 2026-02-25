<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Exception;

/**
 * Exception thrown when attempting to save a Custom Item with a unique hash
 * that already exists in the database.
 * 
 * This prevents duplicate records when unique identifier fields are configured.
 */
class DuplicateUniqueHashException extends \RuntimeException
{
}
