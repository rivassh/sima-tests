<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\ToolInterface;
use App\Modules\Chat\Services\PromptBuilder;
use App\Modules\Chat\Tools\ToolTrait;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * RAG retrieval as an LLM-callable tool.
 *
 * When the LLM decides it needs external knowledge to answer the user,
 * it calls `retrieve_context` with a query string. This tool retrieves
 * relevant chunks from the configured collection and returns them so the
 * LLM can incorporate the grounding in its next turn.
 */
class RetrieveContextTool implements ToolInterface
{
    use ToolTrait;

    public function __construct(
        protected PromptBuilder $promptBuilder,
    ) {
    }

    public function name(): string
    {
        return 'retrieve_context';
    }

    public function isWrite(): bool
    {
        return false;
    }

    /**
     * @param array{query: string, collection: string|null, top_k: int|null} $arguments
     * @return array{context: string, sources: array<int, array{collection: string, score: float, excerpt: string}>, total_chunks: int}
     */
    public function __invoke(array $arguments): array
    {
        $query = (string) ($arguments['query'] ?? '');
        $collection = $arguments['collection'] ?? null;
        $topK = (int) ($arguments['top_k'] ?? 5);

        if ($query === '' || $collection === null) {
            return [
                'context' => '',
                'sources' => [],
                'total_chunks' => 0,
                'error' => 'Both query and collection are required',
            ];
        }

        try {
            $chunks = $this->promptBuilder->retrieveContext($collection, $query, $topK);
        } catch (Throwable $e) {
            Log::warning('RetrieveContextTool failed', ['error' => $e->getMessage()]);

            return [
                'context' => '',
                'sources' => [],
                'total_chunks' => 0,
                'error' => $e->getMessage(),
            ];
        }

        $context = $this->promptBuilder->formatContext($chunks);

        $sources = array_map(function ($chunk) {
            // Chunks may be arrays or stdClass objects from the retriever
            $collection = is_array($chunk) ? ($chunk['collection'] ?? 'unknown') : ($chunk->collection ?? 'unknown');
            $score = is_array($chunk) ? ($chunk['score'] ?? 0) : ($chunk->score ?? 0);
            $content = is_array($chunk) ? ($chunk['content'] ?? $chunk['text'] ?? '') : ($chunk->content ?? $chunk->text ?? '');
            
            return [
                'collection' => $collection,
                'score' => (float) $score,
                'excerpt' => substr($content, 0, 500),
            ];
        }, $chunks);

        return [
            'context' => $context,
            'sources' => $sources,
            'total_chunks' => count($chunks),
        ];
    }

    public function definition(): array
    {
        return [
            'name' => 'retrieve_context',
            'description' => 'Retrieve relevant knowledge chunks from a RAG collection to ground an answer. Use this when the user question requires domain knowledge, candidate/job facts, or organizational policies.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'query' => [
                        'type' => 'string',
                        'description' => 'The search query to find relevant document chunks.',
                    ],
                    'collection' => [
                        'type' => 'string',
                        'description' => 'The knowledge collection to search (e.g. jobvision-chat, candidates, org-docs, hr-policies, health, engineering-standards).',
                    ],
                    'top_k' => [
                        'type' => 'integer',
                        'description' => 'Number of top results to retrieve (default 5, max 20).',
                        'default' => 5,
                    ],
                ],
                'required' => ['query', 'collection'],
            ],
        ];
    }
}