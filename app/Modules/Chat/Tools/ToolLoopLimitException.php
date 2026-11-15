<?php

namespace App\Modules\Chat\Tools;

/**
 * Thrown when the tool execution loop exceeds the configured maximum
 * number of round-trips per user turn.
 */
class ToolLoopLimitException extends \RuntimeException
{
    public function __construct(int $maxRounds)
    {
        parent::__construct("Tool execution loop exceeded the maximum of {$maxRounds} rounds.");
    }
}
