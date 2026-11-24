<?php

namespace App\Services\AI\Exceptions;

use Exception;

class LLMClientException extends Exception
{
    public function __construct(
        string $message = '',
        public int $statusCode = 500,
        public ?array $responseData = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}