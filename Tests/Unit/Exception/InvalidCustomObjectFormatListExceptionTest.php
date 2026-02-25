<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Exception;

use MauticPlugin\CustomObjectsBundle\Exception\InvalidCustomObjectFormatListException;

class InvalidCustomObjectFormatListExceptionTest extends \PHPUnit\Framework\TestCase
{
    public function testAll()
    {
        $exception = new InvalidCustomObjectFormatListException('test');
        $this->assertSame(
            "'test' is not a valid custom object list format.",
            $exception->getMessage()
        );
    }
}
