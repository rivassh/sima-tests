<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\ToolInterface;

/**
 * SearchNetTool — LLM-based knowledge fallback for info not in local DB.
 *
 * Makes a single-shot LLM call via ChatProviderInterface::complete()
 * (no tools passed, no recursion). Results are labeled "external/unverified".
 * General domain, read-only.
 */
class SearchNetTool implements ToolInterface
{
    protected ChatProviderInterface $provider;

    public function __construct(ChatProviderInterface $provider)
    {
        $this->provider = $provider;
    }

    public function name(): string
    {
        return 'search_net';
    }

    public function description(): string
    {
        return 'Search external knowledge for information not available in the local database. Results are labeled external/unverified — treat as unconfirmed and never present as factual candidate data.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => [
                    'type' => 'string',
                    'description' => 'The search query to look up in external knowledge sources.',
                ],
            ],
            'required' => ['query'],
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
        $query = (string) ($arguments['query'] ?? '');

        if (trim($query) === '') {
            return [
                'external_unverified' => '',
                'source' => 'external/unverified',
                'error' => 'Empty search query',
            ];
        }

        $response = $this->provider->complete(
            messages: [
                ['role' => 'system', 'content' => 'You are a helpful search assistant. Answer the user query concisely based on your knowledge.'],
                ['role' => 'user', 'content' => $query],
            ],
            model: '',
            temperature: 0.3,
            maxTokens: null,
            tools: null, // single-shot, no tools → no recursion
        );

        $content = (string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? '');

        return [
            'external_unverified' => $content,
            'source' => 'external/unverified',
            'query' => $query,
        ];
    }
}
