<?php

declare(strict_types=1);

namespace App\Services\Search;

/**
 * Interface for Elasticsearch index management operations.
 *
 * Defines the contract for creating, updating, deleting, and managing
 * Elasticsearch indices including custom analyzers and mappings.
 *
 * @package App\Services\Search
 */
interface IndexManagerInterface
{
    /**
     * Create an index with the specified mapping and settings.
     *
     * @param string $indexName Base index name (will be prefixed)
     * @param array<string, mixed> $mapping The index mapping definition
     * @param array<string, mixed> $settings The index settings (analyzers, etc.)
     * @return array<string, mixed> Create index response
     * @throws \RuntimeException If index creation fails
     */
    public function createIndex(string $indexName, array $mapping, array $settings = []): array;

    /**
     * Check if an index exists.
     *
     * @param string $indexName Base index name
     * @return bool True if index exists
     */
    public function indexExists(string $indexName): bool;

    /**
     * Delete an index.
     *
     * @param string $indexName Base index name
     * @return array<string, mixed> Delete response
     * @throws \RuntimeException If deletion fails
     */
    public function deleteIndex(string $indexName): array;

    /**
     * Update the mapping for an existing index.
     *
     * @param string $indexName Base index name
     * @param array<string, mixed> $mapping New mapping definition
     * @return array<string, mixed> Update mapping response
     * @throws \RuntimeException If mapping update fails
     */
    public function updateMapping(string $indexName, array $mapping): array;

    /**
     * Get the current mapping for an index.
     *
     * @param string $indexName Base index name
     * @return array<string, mixed> Current mapping
     * @throws \RuntimeException If index not found or mapping retrieval fails
     */
    public function getMapping(string $indexName): array;

    /**
     * Create the candidates index with Persian Hazm analyzer and vector mappings.
     *
     * @return array<string, mixed> Create index response
     * @throws \RuntimeException If index creation fails
     */
    public function createCandidatesIndex(): array;

    /**
     * Create all ســـیــمـا indices (candidates, jobs, organizations, etc.).
     *
     * @return array<string, array<string, mixed>> Map of index name to creation response
     * @throws \RuntimeException If any index creation fails
     */
    public function createAllIndices(): array;
}