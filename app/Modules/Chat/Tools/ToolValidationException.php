<?php

namespace App\Modules\Chat\Tools;

/**
 * Thrown when a tool call's arguments fail strict JSON-Schema validation.
 * Validation failures must NOT trigger provider fallback.
 */
class ToolValidationException extends \RuntimeException
{
    public function __construct(string $toolName, array $errors)
    {
        $joined = $errors === [] ? '' : ' ' . implode('; ', $errors);
        parent::__construct("Tool '{$toolName}' validation failed:{$joined}");
    }
}
