<?php

namespace App\Modules\Chat\Tools;

/**
 * Thrown when the primary provider returns a non-infrastructure error
 * (HTTP 4xx, validation error, provider application error).
 *
 * These errors must NOT trigger the Ollama fallback. Only
 * InfrastructureException (HTTP 5xx, connection failure, timeout, transport
 * failure) is eligible for fallback.
 */
class ProviderRequestException extends \RuntimeException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
