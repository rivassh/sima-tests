<?php

namespace App\Modules\Chat\Tools;

/**
 * Thrown by providers ONLY for infrastructure failures: HTTP 5xx,
 * connection failure, network timeout, transport failure.
 *
 * Application/domain errors, schema validation failures, malformed tool
 * calls, unknown tools and authorization failures must use their own
 * exception types so the fallback decorator can distinguish them.
 */
class InfrastructureException extends \RuntimeException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
