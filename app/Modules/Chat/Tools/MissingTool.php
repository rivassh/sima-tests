<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\ToolInterface;

/**
 * MissingTool — signals missing capability instead of hallucinating.
 *
 * When the LLM requests a tool that doesn't exist or a capability that
 * isn't available, it calls missing_tool with {tool_name, reason}.
 * This breaks the tool loop and returns a user-facing message.
 * General domain, read-only.
 */
class MissingTool implements ToolInterface
{
    public function name(): string
    {
        return 'missing_tool';
    }

    public function description(): string
    {
        return 'Signals that a requested capability is not available. Use this instead of hallucinating when you cannot fulfill a request. Provides tool_name and reason for observability and future tool enablement.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'tool_name' => [
                    'type' => 'string',
                    'description' => 'Name of the missing or unavailable tool/capability.',
                ],
                'reason' => [
                    'type' => 'string',
                    'description' => 'Explanation of why the capability is unavailable.',
                ],
            ],
            'required' => ['tool_name', 'reason'],
        ];
    }

    public function isWrite(): bool
    {
        return false;
    }

    public function domain(): string
    {
        return 'general';
    }

    public function execute(array $arguments): array
    {
        $toolName = (string) ($arguments['tool_name'] ?? 'unknown');
        $reason = (string) ($arguments['reason'] ?? 'Not available');

        return [
            'message' => "Missing capability '{$toolName}': {$reason}",
            'suggested_tool' => $toolName,
            'break_loop' => true,
            'source' => 'general',
        ];
    }
}
