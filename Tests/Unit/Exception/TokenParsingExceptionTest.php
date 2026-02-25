<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Exception;

use MauticPlugin\CustomObjectsBundle\Exception\TokenParsingException;
use PHPUnit\Framework\TestCase;

class TokenParsingExceptionTest extends TestCase
{
    public function testCreatesExceptionWithTokenString(): void
    {
        $tokenString = '{custom-object=invalid}';
        $exception = new TokenParsingException($tokenString);

        $this->assertStringContainsString($tokenString, $exception->getMessage());
        $this->assertSame($tokenString, $exception->getTokenString());
    }

    public function testCreatesExceptionWithParseError(): void
    {
        $tokenString = '{custom-object=products:invalid}';
        $parseError = 'Field alias not found';
        $exception = new TokenParsingException($tokenString, $parseError);

        $this->assertStringContainsString($tokenString, $exception->getMessage());
        $this->assertStringContainsString($parseError, $exception->getMessage());
        $this->assertSame($parseError, $exception->getParseError());
    }

    public function testProvidesAccessToTokenString(): void
    {
        $tokenString = '{custom-object=products:name}';
        $exception = new TokenParsingException($tokenString);

        $this->assertSame($tokenString, $exception->getTokenString());
    }

    public function testProvidesAccessToParseError(): void
    {
        $exception = new TokenParsingException('token', 'parse error');

        $this->assertSame('parse error', $exception->getParseError());
    }

    public function testParseErrorCanBeNull(): void
    {
        $exception = new TokenParsingException('token');

        $this->assertNull($exception->getParseError());
    }

    public function testSupportsErrorCodeAndPrevious(): void
    {
        $previous = new \RuntimeException('Previous error');
        $exception = new TokenParsingException('token', 'error', 123, $previous);

        $this->assertSame(123, $exception->getCode());
        $this->assertSame($previous, $exception->getPrevious());
    }

    public function testFormatsMessageCorrectly(): void
    {
        $exception = new TokenParsingException('{test}', 'Invalid syntax');

        $expected = 'Failed to parse token "{test}": Invalid syntax';
        $this->assertSame($expected, $exception->getMessage());
    }

    public function testFormatsMessageWithoutParseError(): void
    {
        $exception = new TokenParsingException('{test}');

        $expected = 'Failed to parse token "{test}"';
        $this->assertSame($expected, $exception->getMessage());
    }
}
