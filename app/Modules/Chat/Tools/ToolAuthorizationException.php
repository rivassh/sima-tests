<?php

namespace App\Modules\Chat\Tools;

/**
 * Thrown when the authenticated user/authorization context is not
 * permitted to execute a tool. Must never trigger provider fallback.
 */
class ToolAuthorizationException extends \RuntimeException
{
    public function __construct(string $toolName, ?string $reason = null)
    {
        parent::__construct(
            "Tool '{$toolName}' is not authorized for the current context."
            . ($reason !== null ? " Reason: {$reason}" : '')
        );
    }
}
