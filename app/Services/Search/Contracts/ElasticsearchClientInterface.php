<?php

namespace App\Services\Search\Contracts;

/**
 * Interface for Elasticsearch client operations.
 *
 * Provides a clean abstraction for Elasticsearch interactions,
 * enabling testing and potential backend swapping.
 *
 * @package App\Services\Search\Contracts
 */
interface ElasticsearchClientInterface
{
    /**
     * Index a single document.
     *
     * @param string $index Target index name
     * @param string $id Document ID
     * @param array<string, mixed> $document Document data
     * @param array<string, mixed> $options Additional options (routing, pipeline, etc.)
     * @return array{id: string, result: string, _index: string, _version: int, _shards: array}
     */
    public function index(string $index, string $id, array $document, array $options = []): array;

    /**
     * Bulk index multiple documents.
     *
     * @param array<int, array{index: string, id: string, document: array<string, mixed>}> $operations
     * @return array{took: int, errors: bool, items: array}
     */
    public function bulk(array $operations): array;

    /**
     * Search documents.
     *
     * @param string|array $index Target index(es)
     * @param array<string, mixed> $body Query DSL body
     * @param array<string, mixed> $options Additional options (size, from, sort, etc.)
     * @return array{hits: array{total: int|array, max_score: float|null, hits: array}, took: int, _shards: array}
     */
    public function search(string|array $index, array $body, array $options = []): array;

    /**
     * Get a document by ID.
     *
     * @param string $index
     * @param string $id
     * @return array{_index: string, _id: string, _version: int, _source: array, found: bool}
     */
    public function get(string $index, string $id): array;

    /**
     * Update a document by ID (partial update).
     *
     * @param string $index
     * @param string $id
     * @param array<string, mixed> $doc Partial document to merge
     * @return array{id: string, result: string, _index: string, _version: int}
     */
    public function update(string $index, string $id, array $doc): array;

    /**
     * Delete a document by ID.
     *
     * @param string $index
     * @param string $id
     * @return array{id: string, result: string, _index: string, _version: int}
     */
    public function delete(string $index, string $id): array;

    /**
     * Check if an index exists.
     *
     * @param string $index
     * @return bool
     */
    public function indexExists(string $index): bool;

    /**
     * Create an index with mapping and settings.
     *
     * @param string $index
     * @param array<string, mixed> $body Settings and mappings
     * @return array{acknowledged: bool, shards_acknowledged: bool, index: string}
     */
    public function createIndex(string $index, array $body): array;

    /**
     * Delete an index.
     *
     * @param string $index
     * @return array{acknowledged: bool}
     */
    public function deleteIndex(string $index): array;

    /**
     * Refresh an index (make recent changes visible).
     *
     * @param string|array $index
     * @return array
     */
    public function refresh(string|array $index): array;

    /**
     * Get cluster health.
     *
     * @return array{status: string, number_of_nodes: int, active_shards: int, ...}
     */
    public function clusterHealth(): array;

    /**
     * Ping the cluster.
     *
     * @return bool
     */
    public function ping(): bool;

    /**
     * Get the underlying client for advanced operations.
     *
     * @return mixed
     */
    public function getClient(): mixed;

    /**
     * Resolve an index suffix (e.g. `candidates`) to the fully-qualified index
     * name using the configured prefix (e.g. `sima_candidates`).
     *
     * @param string $suffix Logical index name, without prefix
     * @return string
     */
    public function resolveIndex(string $suffix = ''): string;

    /**
     * Get the adapter configuration (hosts, index_prefix, ...).
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array;
}