<?php

namespace App\Modules\Chat\Tools;

/**
 * Thrown when the model requests a tool that is not registered or not
 * enabled for the current request. The orchestrator must never silently
 * fall back to another tool.
 */
class UnknownToolException extends \InvalidArgumentException
{
    public function __construct(string $toolName, array $available = [])
    {
        $available = $available === [] ? [] : array_values($available);
        parent::__construct(
            "Tool not registered or not enabled: '{$toolName}'."
            . ($available === [] ? '' : ' Available: ' . implode(', ', $available))
        );
    }
}
