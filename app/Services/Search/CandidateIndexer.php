<?php

namespace App\Services\Search;

use App\Models\Candidate;
use App\Services\Search\Contracts\ElasticsearchClientInterface;
use App\Services\Search\Schema\IndexSchemaFactory;
use Elastic\Elasticsearch\Response\Elasticsearch as ElasticsearchResponse;
use Illuminate\Support\Collection;

/**
 * Synchronises `candidates` rows into the `sima_candidates` Elasticsearch index.
 *
 * Responsibilities:
 * - create/refresh the index with the candidate mapping
 * - map an Eloquent {@see Candidate} to the ES document shape
 * - bulk-index a chunk of candidates (used by `php artisan search:index`)
 *
 * Search time behaviour lives in {@see Services\SearchService}; this class only
 * handles the write (ETL) side.
 *
 * @package App\Services\Search
 */
class CandidateIndexer
{
    /** Default number of rows per bulk request. */
    public const DEFAULT_CHUNK_SIZE = 500;

    /** Vector width used when creating the index (matches the schema default). */
    public const EMBEDDING_DIMENSIONS = 768;

    public function __construct(
        private readonly ElasticsearchClientInterface $client,
        private readonly IndexSchemaFactory $schemaFactory,
    ) {
    }

    /**
     * Fully-qualified index name (`sima_candidates` by default).
     */
    public function indexName(): string
    {
        return $this->client->resolveIndex('candidates');
    }

    /**
     * Whether the search backend answers ping.
     */
    public function isAvailable(): bool
    {
        return $this->client->ping();
    }

    /**
     * Create the candidates index if it does not exist yet.
     *
     * @param bool $dropExisting Recreate the index from scratch
     * @return bool True when the index exists after the call
     */
    public function ensureIndex(bool $dropExisting = false): bool
    {
        $index = $this->indexName();

        if ($dropExisting && $this->client->indexExists('candidates')) {
            $this->client->deleteIndex('candidates');
        }

        if ($this->client->indexExists('candidates')) {
            return true;
        }

        // The ICU plugin (analysis-icu) provides `icu_normalizer`, which the
        // Persian analyzer needs. When the cluster lacks the plugin the first
        // create fails; retry with the plain standard analyzer so the index
        // still exists and search degrades instead of breaking.
        foreach ([true, false] as $persian) {
            try {
                $this->client->createIndex('candidates', $this->schema($persian));

                if ($this->client->indexExists('candidates')) {
                    $this->client->refresh($index);

                    return true;
                }
            } catch (\Throwable $e) {
                if ($persian) {
                    continue;
                }

                throw $e;
            }
        }

        return false;
    }

    /**
     * Build the index body, forcing settings that a single dev node accepts.
     *
     * @param bool $persian Enable the Persian Hazm analyzer
     * @return array{settings: array<string, mixed>, mappings: array<string, mixed>}
     */
    private function schema(bool $persian): array
    {
        $schema = $this->schemaFactory->candidate(self::EMBEDDING_DIMENSIONS, $persian);

        // A single node cannot allocate replicas, so force them to zero for dev.
        $schema['settings']['number_of_replicas'] = 0;

        return $schema;
    }

    /**
     * Map a Candidate model to the Elasticsearch document shape.
     *
     * @param Candidate $candidate
     * @return array<string, mixed>
     */
    public function toDocument(Candidate $candidate): array
    {
        $firstName = trim((string) ($candidate->first_name ?? ''));
        $lastName = trim((string) ($candidate->last_name ?? ''));
        $fullName = trim((string) ($candidate->full_name ?? ''));

        if ($fullName === '') {
            $fullName = trim($firstName . ' ' . $lastName);
        }

        $document = [
            'id' => (string) $candidate->id,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'full_name' => $fullName,
            'email' => (string) ($candidate->email ?? ''),
            'phone' => (string) ($candidate->phone ?? ''),
            'location' => null,
            'location_name' => (string) ($candidate->location ?? ''),
            'skills' => array_values($candidate->skills ?? []),
            'experience_years' => (int) ($candidate->experience_years ?? 0),
            'experience_level' => null,
            'expected_salary' => (int) ($candidate->expected_salary ?? 0),
            'currency' => (string) ($candidate->currency ?? ''),
            'employment_type' => (string) ($candidate->employment_type ?? ''),
            'education_level' => (string) ($candidate->education_level ?? ''),
            'status' => (string) ($candidate->status ?? Candidate::STATUS_APPLIED),
            'job_post_id' => $candidate->job_post_id !== null ? (int) $candidate->job_post_id : null,
            'source' => (string) ($candidate->source ?? ''),
            'source_id' => (string) ($candidate->external_id ?? ''),
            'resume' => trim((string) (($candidate->raw_profile['resume_text'] ?? ''))),
            'indexed_at' => now()->toIso8601String(),
            'created_at' => optional($candidate->created_at)->toIso8601String(),
        ];

        // The `embedding` field uses cosine similarity, which rejects zero-magnitude
        // vectors. Only send a vector when a real one is available; BM25 search keeps
        // working without it and vector search activates once embeddings are produced.
        $embedding = $this->resolveEmbedding($candidate);

        if ($embedding !== null) {
            $document['embedding'] = $embedding;
        }

        return $document;
    }

    /**
     * Read a stored embedding, or null when none is available.
     *
     * @return list<float>|null
     */
    private function resolveEmbedding(Candidate $candidate): ?array
    {
        $raw = $candidate->raw_profile['embedding'] ?? null;

        if (!is_array($raw) || $raw === []) {
            return null;
        }

        $vector = array_values(array_map(static fn ($v): float => (float) $v, $raw));

        // A zero vector is valid JSON but rejected by cosine similarity.
        $magnitude = sqrt(array_sum(array_map(static fn (float $v): float => $v * $v, $vector)));

        return $magnitude > 0.0 ? $vector : null;
    }

    /**
     * Index or update a single candidate.
     *
     * @return array<string, mixed>
     */
    public function indexOne(Candidate $candidate): array
    {
        $this->ensureIndex();

        return $this->client->index(
            'candidates',
            (string) $candidate->id,
            $this->toDocument($candidate)
        );
    }

    /**
     * Remove a single candidate from the index.
     *
     * @return array<string, mixed>|null Null when the index does not exist
     */
    public function deleteOne(string $candidateId): ?array
    {
        if (!$this->client->indexExists('candidates')) {
            return null;
        }

        try {
            return $this->client->delete('candidates', $candidateId);
        } catch (\Throwable $e) {
            // Missing documents surface as exceptions in the low-level client;
            // treat them as a no-op so re-indexing stays idempotent.
            return null;
        }
    }

    /**
     * Bulk-index every candidate, chunk by chunk.
     *
     * @param int $chunkSize Rows per bulk request
     * @param callable|null $progress Receives (processed, total)
     * @return array{indexed: int, failed: int, total: int, index: string, took: int}
     */
    public function indexAll(int $chunkSize = self::DEFAULT_CHUNK_SIZE, ?callable $progress = null): array
    {
        $this->ensureIndex();

        $chunkSize = max(1, $chunkSize);
        $total = Candidate::query()->count();
        $indexed = 0;
        $failed = 0;
        $took = 0;

        Candidate::query()
            ->orderBy('id')
            ->chunkById($chunkSize, function (Collection $candidates) use (&$indexed, &$failed, &$took, &$total, $progress): void {
                $operations = [];

                foreach ($candidates as $candidate) {
                    $operations[] = [
                        'index' => [
                            '_index' => $this->indexName(),
                            '_id' => (string) $candidate->id,
                        ],
                    ];
                    $operations[] = $this->toDocument($candidate);
                }

                if ($operations === []) {
                    return;
                }

                $response = $this->bulkRaw($operations);
                $took += (int) ($response['took'] ?? 0);

                foreach ($response['items'] ?? [] as $item) {
                    $result = $item['index'] ?? [];
                    $status = (int) ($result['status'] ?? 0);

                    if ($status >= 200 && $status < 300) {
                        $indexed++;
                    } else {
                        $failed++;
                    }
                }

                if ($progress !== null) {
                    $progress($indexed + $failed, $total);
                }
            });

        $this->client->refresh($this->indexName());

        return [
            'indexed' => $indexed,
            'failed' => $failed,
            'total' => $total,
            'index' => $this->indexName(),
            'took' => $took,
        ];
    }

    /**
     * Send a raw NDJSON-style bulk payload through the low-level client.
     *
     * The adapter's `bulk()` helper expects an `index` key per operation, which
     * does not map cleanly onto Elasticsearch's action/document pairs, so the
     * payload is issued directly here.
     *
     * @param array<int, mixed> $operations
     * @return array<string, mixed>
     */
    private function bulkRaw(array $operations): array
    {
        $params = [
            'index' => $this->indexName(),
            'body' => $operations,
            'refresh' => false,
        ];

        $client = $this->client->getClient();
        $response = $client->bulk($params);

        if ($response instanceof ElasticsearchResponse) {
            return $response->asArray();
        }

        return is_array($response) ? $response : ['raw' => $response];
    }
}