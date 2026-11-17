<?php

namespace App\Modules\Chat\Tools;

use App\Modules\Chat\Contracts\CollectionRegistryInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Contracts\ToolInterface;
use App\Modules\Chat\Rag\HybridRetrieval;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hybrid (keyword + vector) search exposed as an LLM-callable tool.
 *
 * Wraps HybridRetrieval, which unions a keyword (ILIKE) leg with the pgvector
 * semantic leg and fuses them with Reciprocal Rank Fusion (RRF). This keeps
 * exact identifiers (a job title copied verbatim, a candidate id) AND
 * paraphrases ("مهندس مکانیک" ≈ "mechanical engineer") in the same ranking,
 * and degrades gracefully to keyword-only when pgvector is unavailable.
 *
 * The `keywords` argument augments the query string fed to both legs, which
 * is useful when the user's sentence mixes exact technical terms with
 * semantic intent. Fusion uses a fixed RRF constant, so no weighting
 * parameters are exposed here.
 */
class HybridSearchTool implements ToolInterface
{
    use ToolTrait;

    /**
     * Maximum number of characters kept from a chunk body in a result snippet.
     */
    protected const SNIPPET_LENGTH = 320;

    public function __construct(
        protected RagRetrieverInterface $hybridRetrieval,
        protected CollectionRegistryInterface $registry,
    ) {}

    public function name(): string
    {
        return 'hybrid_search';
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
            'name' => 'hybrid_search',
            'description' => 'Perform hybrid search (keyword + vector) over a collection with Reciprocal Rank Fusion. Use when the user query has BOTH exact terms AND semantic intent (e.g. "مهندس مکانیک با مهارت SolidWorks", "job posts with Python AND machine learning", "پایتون و یادگیری ماشین"). Returns ranked results with fused scores. Better than vector_search alone for technical queries with specific keywords. Choose the collection from the registered corpora (jobvision-chat, candidates, hr-departments, ...).',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'collection' => [
                        'type' => 'string',
                        'description' => 'Name of the knowledge collection to search (e.g. jobvision-chat, candidates, hr-departments). Must match a registered collection.',
                    ],
                    'query' => [
                        'type' => 'string',
                        'description' => 'The primary search query (natural language, Persian or English).',
                    ],
                    'keywords' => [
                        'type' => 'array',
                        'description' => 'Optional extra keywords/aliases (Persian or English) appended to the query so the keyword leg can match exact terms (e.g. ["SolidWorks", "مکانیک"]).',
                        'items' => ['type' => 'string'],
                    ],
                    'top_k' => [
                        'type' => 'integer',
                        'description' => 'Number of top results to return (default 10, min 1, max 50).',
                        'default' => 10,
                        'minimum' => 1,
                        'maximum' => 50,
                    ],
                ],
                'required' => ['collection', 'query'],
            ],
        ];
    }

    /**
     * @param  array{collection?: string, query?: string, keywords?: array<int,string>, top_k?: int}  $arguments
     * @return array<string,mixed>
     */
    public function __invoke(array $arguments): array
    {
        $collection = trim((string) ($arguments['collection'] ?? ''));
        $query = trim((string) ($arguments['query'] ?? ''));
        $keywords = is_array($arguments['keywords'] ?? null)
            ? array_values(array_filter(array_map('strval', $arguments['keywords']), fn ($k) => trim($k) !== ''))
            : [];
        $topK = max(1, min(50, (int) ($arguments['top_k'] ?? config('chat.tools.defaults.hybrid_search.top_k', 10))));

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

        $effectiveQuery = $keywords === [] ? $query : $query.' '.implode(' ', $keywords);

        $start = microtime(true);

        try {
            $raw = $this->hybridRetrieval->retrieve($collection, $effectiveQuery, $topK);
        } catch (Throwable $e) {
            Log::warning('HybridSearchTool failed', [
                'collection' => $collection,
                'error' => $e->getMessage(),
            ]);

            return [
                'error' => 'Hybrid search failed.',
                'error_code' => 'SEARCH_FAILED',
                'collection' => $collection,
            ];
        }

        $results = [];
        foreach ($raw as $row) {
            $distance = $this->distance($row);
            $metadata = $this->metadata($row);

            $results[] = [
                'id' => $this->resultId($row, $metadata),
                'title' => $this->resultTitle($row, $metadata),
                'score' => round(max(0.0, 1.0 - $distance), 4),
                'distance' => round($distance, 4),
                'doc_type' => (string) ($this->field($row, 'doc_type') ?? ($metadata['doc_type'] ?? $metadata['source_type'] ?? '')),
                'snippet' => $this->snippet((string) ($this->field($row, 'content') ?? '')),
            ];
        }

        $out = [
            'query' => $query,
            'keywords' => $keywords,
            'collection' => $collection,
            'total_found' => count($results),
            'returned' => count($results),
            'top_results' => $results,
            'search_stats' => [
                'took_ms' => (int) round((microtime(true) - $start) * 1000),
                'top_k' => $topK,
                'fusion' => 'rrf',
                'vector_available' => $this->vectorAvailable(),
            ],
        ];

        // Empty result: explicitly tell the model not to keep retrying.
        if ($results === []) {
            $out['hint'] = "No results for collection '{$collection}'. The collection may not be indexed yet or nothing matched. Do not retry the same search; answer from other context or tell the user nothing was found.";
        }

        return $out;
    }

    protected function vectorAvailable(): bool
    {
        if ($this->hybridRetrieval instanceof HybridRetrieval && method_exists($this->hybridRetrieval, 'available')) {
            return (bool) $this->hybridRetrieval->available();
        }

        return true;
    }

    protected function field(mixed $row, string $key): mixed
    {
        if (is_array($row)) {
            return $row[$key] ?? null;
        }

        return is_object($row) ? ($row->{$key} ?? null) : null;
    }

    /**
     * @return array<string,mixed>
     */
    protected function metadata(mixed $row): array
    {
        $metadata = $this->field($row, 'metadata');

        if (is_array($metadata)) {
            return $metadata;
        }

        return is_object($metadata) ? (array) $metadata : [];
    }

    protected function distance(mixed $row): float
    {
        $distance = $this->field($row, 'distance');

        return is_numeric($distance) ? (float) $distance : 0.0;
    }

    protected function resultId(mixed $row, array $metadata): string
    {
        $id = $metadata['doc_id'] ?? $metadata['source_id'] ?? $this->field($row, 'source_id') ?? $this->field($row, 'id') ?? '';

        return (string) $id;
    }

    protected function resultTitle(mixed $row, array $metadata): string
    {
        $title = $metadata['title'] ?? null;

        if (is_string($title) && trim($title) !== '') {
            return trim($title);
        }

        return (string) ($metadata['doc_id'] ?? $this->field($row, 'source_id') ?? $this->field($row, 'id') ?? '');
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
