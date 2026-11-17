<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\CollectionRegistryInterface;
use App\Modules\Chat\Contracts\ToolInterface;
use App\Modules\Chat\Rag\VectorRetrieval;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Semantic vector search exposed as an LLM-callable tool.
 *
 * Unlike `retrieve_context`, this tool returns the RAW ranked matches
 * (id, title, score, snippet) instead of a formatted RAG context block, so
 * the model can reason over individual results and decide what to do next
 * (e.g. feed a job description into `candidates`, or render a UI table).
 *
 * Search runs over the pgvector `document_chunks` index. The `collection`
 * argument selects the corpus (jobvision-chat, candidates, hr-departments,
 * ...). Collections are declared in config/collections.php (or the DB
 * `collections` table) and validated against the CollectionRegistry at
 * runtime — the model may pass any name, and an unknown one yields a
 * helpful error listing the valid collections.
 */
class VectorSearchTool implements ToolInterface
{
    use ToolTrait;

    /**
     * Maximum number of characters kept from a chunk body in a result snippet.
     */
    protected const SNIPPET_LENGTH = 320;

    public function __construct(
        protected VectorRetrieval $vectorRetrieval,
        protected CollectionRegistryInterface $registry,
    ) {}

    public function name(): string
    {
        return 'vector_search';
    }

    public function isWrite(): bool
    {
        return false;
    }

    public function domain(): string
    {
        return 'search';
    }

    /**
     * @return array<string,mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'vector_search',
            'description' => 'Perform semantic vector search over a knowledge collection (job posts, candidates, departments, documents, etc.). Use when the user asks to find items by meaning/similarity (e.g. "پیدا کن آگهی‌های شبیه به...", "جستجوی معنایی برای...", "find jobs similar to..."). Returns ranked results with similarity scores and metadata. Choose the collection from the registered corpora (jobvision-chat, candidates, hr-departments, hr-employees, org-docs, hr-policies, engineering-standards, ...). Does NOT format context for RAG — use retrieve_context for that.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'collection' => [
                        'type' => 'string',
                        'description' => 'Name of the knowledge collection to search (e.g. jobvision-chat, candidates, hr-departments, org-docs). Must match a registered collection.',
                    ],
                    'query' => [
                        'type' => 'string',
                        'description' => 'The semantic search query (natural language, Persian or English).',
                    ],
                    'top_k' => [
                        'type' => 'integer',
                        'description' => 'Number of top results to return (default 10, min 1, max 50).',
                        'default' => 10,
                        'minimum' => 1,
                        'maximum' => 50,
                    ],
                    'filters' => [
                        'type' => 'object',
                        'description' => 'Optional metadata equality filters applied to the results (e.g. {"source_type": "job_post"}). Keys are matched against each result\'s top-level fields first, then its metadata.',
                        'additionalProperties' => true,
                    ],
                    'score_threshold' => [
                        'type' => 'number',
                        'description' => 'Maximum cosine distance (0 = identical, 2 = opposite) for a result to be kept. Results with a distance above this value are dropped (default 0.75).',
                        'default' => 0.75,
                        'minimum' => 0,
                        'maximum' => 2,
                    ],
                ],
                'required' => ['collection', 'query'],
            ],
        ];
    }

    /**
     * @param  array{collection?: string, query?: string, top_k?: int, filters?: array<string,mixed>, score_threshold?: float}  $arguments
     * @return array<string,mixed>
     */
    public function __invoke(array $arguments): array
    {
        $collection = trim((string) ($arguments['collection'] ?? ''));
        $query = trim((string) ($arguments['query'] ?? ''));
        $topK = max(1, min(50, (int) ($arguments['top_k'] ?? config('chat.tools.defaults.vector_search.top_k', 10))));
        $threshold = (float) ($arguments['score_threshold'] ?? config('chat.tools.defaults.vector_search.score_threshold', 0.75));
        $filters = is_array($arguments['filters'] ?? null) ? $arguments['filters'] : [];

        if ($collection === '' || $query === '') {
            return [
                'error' => 'Both "collection" and "query" are required.',
                'error_code' => 'INVALID_ARGS',
            ];
        }

        if (! $this->registry->has($collection)) {
            return [
                'error' => "Unknown collection '{$collection}'.",
                'error_code' => 'UNKNOWN_COLLECTION',
                'available_collections' => array_values($this->registry->names()),
            ];
        }

        $start = microtime(true);

        try {
            $raw = $this->vectorRetrieval->search($collection, $query, $topK);
        } catch (Throwable $e) {
            Log::warning('VectorSearchTool failed', [
                'collection' => $collection,
                'error' => $e->getMessage(),
            ]);

            return [
                'error' => 'Vector search failed.',
                'error_code' => 'SEARCH_FAILED',
                'collection' => $collection,
            ];
        }

        $totalScanned = count($raw);
        $results = [];
        $filteredByThreshold = 0;
        $filteredByMeta = 0;

        foreach ($raw as $row) {
            $distance = (float) ($row['distance'] ?? 1.0);

            if ($distance > $threshold) {
                $filteredByThreshold++;

                continue;
            }

            if ($filters !== [] && ! $this->matchesFilters($row, $filters)) {
                $filteredByMeta++;

                continue;
            }

            $results[] = [
                'id' => (string) ($row['source_id'] ?? $row['id'] ?? ''),
                'title' => $this->resultTitle($row),
                'score' => round(max(0.0, 1.0 - $distance), 4),
                'distance' => round($distance, 4),
                'doc_type' => (string) ($row['doc_type'] ?? ''),
                'snippet' => $this->snippet((string) ($row['content'] ?? '')),
            ];
        }

        $out = [
            'query' => $query,
            'collection' => $collection,
            'total_found' => count($results),
            'returned' => count($results),
            'top_results' => $results,
            'search_stats' => [
                'took_ms' => (int) round((microtime(true) - $start) * 1000),
                'top_k' => $topK,
                'score_threshold' => $threshold,
                'candidates_scanned' => $totalScanned,
                'filtered_by_threshold' => $filteredByThreshold,
                'filtered_by_metadata' => $filteredByMeta,
                'vector_available' => $this->vectorRetrieval->available(),
            ],
        ];

        // When nothing comes back, tell the model explicitly why and that it
        // should NOT keep retrying the same search — this is what prevents a
        // pointless tool loop when a collection has not been indexed yet.
        if ($results === []) {
            $out['hint'] = $totalScanned === 0
                ? "No chunks are indexed for collection '{$collection}' (the vector index has not been built for it). Do not retry this search; answer from other context or tell the user this collection is not indexed yet."
                : 'No results for this query passed the score_threshold. Try a broader/different query once, then answer from other context instead of repeating the same search.';
        }

        return $out;
    }

    /**
     * @param  array<string,mixed>  $row
     * @return array<string,mixed>
     */
    protected function resultTitle(array $row): string
    {
        $metadata = is_array($row['metadata'] ?? null) ? $row['metadata'] : [];
        $title = $metadata['title'] ?? null;

        if (is_string($title) && trim($title) !== '') {
            return trim($title);
        }

        return (string) ($row['source_id'] ?? $row['id'] ?? '');
    }

    /**
     * @param  array<string,mixed>  $row
     * @param  array<string,mixed>  $filters
     */
    protected function matchesFilters(array $row, array $filters): bool
    {
        $metadata = is_array($row['metadata'] ?? null) ? $row['metadata'] : [];

        foreach ($filters as $key => $expected) {
            $actual = array_key_exists($key, $row) ? $row[$key] : ($metadata[$key] ?? null);

            if ((string) $actual !== (string) $expected) {
                return false;
            }
        }

        return true;
    }

    protected function snippet(string $content): string
    {
        $content = trim(preg_replace('/\s+/u', ' ', $content) ?? $content);

        if (mb_strlen($content) <= self::SNIPPET_LENGTH) {
            return $content;
        }

        return mb_substr($content, 0, self::SNIPPET_LENGTH).'...';
    }
}
