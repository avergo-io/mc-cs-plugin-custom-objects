<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Exception;

/**
 * Exception thrown when token parsing fails.
 *
 * This specific exception allows callers to distinguish token syntax errors
 * from other types of exceptions, enabling targeted error handling and
 * user-friendly error messages.
 */
class TokenParsingException extends \RuntimeException
{
    private string $tokenString;
    private ?string $parseError;

    public function __construct(
        string $tokenString,
        ?string $parseError = null,
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        $this->tokenString = $tokenString;
        $this->parseError = $parseError;

        $message = sprintf(
            'Failed to parse token "%s"%s',
            $tokenString,
            $parseError ? ': '.$parseError : ''
        );

        parent::__construct($message, $code, $previous);
    }

    public function getTokenString(): string
    {
        return $this->tokenString;
    }

    public function getParseError(): ?string
    {
        return $this->parseError;
    }
}
