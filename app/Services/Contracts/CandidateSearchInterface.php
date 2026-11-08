<?php

declare(strict_types=1);

namespace App\Services\Search;

use Elastic\Elasticsearch\Client;

/**
 * Interface for search operations on candidate data.
 *
 * Defines the CQRS read-side contract for querying Elasticsearch,
 * supporting hybrid search (BM25 + vector), filtering by skills,
 * salary, location, and experience, and facet aggregation.
 *
 * @package App\Services\Search
 */
interface CandidateSearchInterface
{
    /**
     * Index a single candidate document.
     *
     * @param array<string, mixed> $document Candidate document to index
     * @param string|null $id Optional document ID
     * @return array<string, mixed> Index response
     * @throws \RuntimeException If indexing fails
     */
    public function indexCandidate(array $document, ?string $id = null): array;

    /**
     * Index multiple candidate documents in bulk.
     *
     * @param array<int, array<string, mixed>> $documents Array of candidate documents
     * @return array<string, mixed> Bulk index response
     * @throws \RuntimeException If bulk indexing fails
     */
    public function indexCandidatesBulk(array $documents): array;

    /**
     * Search candidates with hybrid query (BM25 + vector).
     *
     * @param array<string, mixed> $searchParams Search parameters including query, filters, pagination
     * @return array<string, mixed> Search results with hits, total, and aggregations
     * @throws \RuntimeException If search fails
     */
    public function searchCandidates(array $searchParams): array;

    /**
     * Get a single candidate by ID.
     *
     * @param string $candidateId Candidate ID
     * @return array<string, mixed>|null Candidate document or null if not found
     * @throws \RuntimeException If retrieval fails
     */
    public function getCandidate(string $candidateId): ?array;

    /**
     * Delete a candidate from the index.
     *
     * @param string $candidateId Candidate ID
     * @return array<string, mixed> Delete response
     * @throws \RuntimeException If deletion fails
     */
    public function deleteCandidate(string $candidateId): array;

    /**
     * Refresh the candidates index to make recent changes searchable.
     *
     * @return array<string, mixed> Refresh response
     */
    public function refreshIndex(): array;

    /**
     * Get search suggestions (autocomplete) for a prefix.
     *
     * @param string $prefix Search prefix
     * @param int $limit Maximum number of suggestions
     * @return array<string> List of suggestions
     */
    public function getSuggestions(string $prefix, int $limit = 10): array;
}