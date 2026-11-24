<?php

namespace App\Services\Search\Services;

use App\Services\Search\Contracts\ElasticsearchClientInterface;
use App\Services\Search\Schema\IndexSchemaFactory;
use Illuminate\Support\Arr;

/**
 * High-level search service for talent queries.
 *
 * Provides structured search tools for agent tool calling:
 * - Filter by skills, salary, location, experience
 * - Hybrid search combining vector similarity + BM25 text search
 * - Pagination and sorting
 * - Faceted search capabilities
 *
 * @package App\Services\Search\Services
 */
class SearchService
{
    /** @var ElasticsearchClientInterface */
    protected $client;

    /** @var IndexSchemaFactory */
    protected $schemaFactory;

    /** @var int Default number of results to return */
    protected int $defaultLimit = 50;

    /**
     * Constructor.
     *
     * @param ElasticsearchClientInterface $client ES client instance
     * @param IndexSchemaFactory $schemaFactory Schema factory
     */
    public function __construct(
        ElasticsearchClientInterface $client,
        IndexSchemaFactory $schemaFactory
    ) {
        $this->client = $client;
        $this->schemaFactory = $schemaFactory;
    }

    /**
     * Get the configured client.
     *
     * @return ElasticsearchClientInterface
     */
    public function getClient(): ElasticsearchClientInterface
    {
        return $this->client;
    }

    /**
     * Search candidates with filters and sorting.
     *
     * Supports agent tool calling with parameters:
     * - skills: array of skill terms to match
     * - salary_min: minimum expected salary
     * - salary_max: maximum expected salary
     * - location: geographic location filter
     * - experience_min: minimum years of experience
     * - experience_max: maximum years of experience
     * - employment_type: full_time, contract, etc.
     * - education_level: degree level filter
     *
     * @param array $params Search parameters
     * @return array{results: array, total: int, took: int, facets?: array}
     */
    public function searchCandidates(array $params): array
    {
        $skills = Arr::get($params, 'skills', []);
        $salaryMin = Arr::get($params, 'salary_min', null);
        $salaryMax = Arr::get($params, 'salary_max', null);
        $location = Arr::get($params, 'location', null);
        $experienceMin = Arr::get($params, 'experience_min', null);
        $experienceMax = Arr::get($params, 'experience_max', null);
        $employmentType = Arr::get($params, 'employment_type', null);
        $educationLevel = Arr::get($params, 'education_level', null);
        $limit = Arr::get($params, 'limit', $this->defaultLimit);
        $offset = Arr::get($params, 'offset', 0);
        $sortBy = Arr::get($params, 'sort_by', 'relevance');
        $sortOrder = Arr::get($params, 'sort_order', 'desc');

        // Build hybrid query
        $query = $this->buildHybridQuery(
            $skills,
            $salaryMin,
            $salaryMax,
            $location,
            $experienceMin,
            $experienceMax,
            $employmentType,
            $educationLevel
        );

        // Execute search
        $result = $this->client->search($this->buildSearchParams($query, $limit, $offset, $sortBy, $sortOrder));

        return [
            'results' => $this->formatResults($result['hits']['hits'] ?? []),
            'total' => $result['hits']['total']['value'] ?? $result['hits']['total'] ?? 0,
            'took' => $result['took'] ?? 0,
            'facets' => $result['facets'] ?? null,
        ];
    }

    /**
     * Build a hybrid query combining vector similarity + BM25 text search.
     *
     * This enables searching both by content similarity (embedding) and
     * by text relevance (skills, location, etc.).
     *
     * @param array $skills Skills to search for
     * @param int|null $salaryMin Minimum salary
     * @param int|null $salaryMax Maximum salary
     * @param string|null $location Location filter
     * @param int|null $experienceMin Minimum experience years
     * @param int|null $experienceMax Maximum experience years
     * @param string|null $employmentType Employment type
     * @param string|null $educationLevel Education level
     * @return array Elasticsearch DSL query
     */
    protected function buildHybridQuery(
        array $skills,
        ?int $salaryMin,
        ?int $salaryMax,
        ?string $location,
        ?int $experienceMin,
        ?int $experienceMax,
        ?string $employmentType,
        ?string $educationLevel
    ): array {
        // Vector similarity clause (if we have embedding data)
        $vectorClause = [];

        // Term-level filters
        $termFilters = [];

        // Text search clause
        $textClause = [];

        // Skills search
        if (!empty($skills)) {
            $skillsQuery = [];
            foreach ($skills as $skill) {
                $skillsQuery[] = [
                    'match' => [
                        'skills' => [
                            'query' => $skill,
                            'fuzziness' => 'auto',
                        ],
                    ],
                ];
            }

            // OR all skill queries together
            if (count($skillsQuery) === 1) {
                $textClause[] = $skillsQuery[0];
            } else {
                $textClause[] = [
                    'bool' => [
                        'should' => $skillsQuery,
                        'minimum_match' => 1,
                    ],
                ];
            }
        }

        // Salary filter
        if ($salaryMin !== null) {
            $termFilters[] = [
                'range' => [
                    'expected_salary' => [
                        'minimum' => $salaryMin,
                        'inclusive' => 'true',
                    ],
                ],
            ];
        }

        if ($salaryMax !== null) {
            $termFilters[] = [
                'range' => [
                    'expected_salary' => [
                        'maximum' => $salaryMax,
                        'inclusive' => 'true',
                    ],
                ],
            ];
        }

        // Location filter (geo or exact match)
        if ($location !== null) {
            $termFilters[] = [
                'term' => ['location_name' => $location],
            ];
        }

        // Experience filter
        if ($experienceMin !== null) {
            $termFilters[] = [
                'range' => ['experience_years' => ['minimum' => $experienceMin]]];
        }

        if ($experienceMax !== null) {
            $termFilters[] = [
                'range' => ['experience_years' => ['maximum' => $experienceMax]]];
        }

        // Employment type filter
        if ($employmentType !== null) {
            $termFilters[] = ['term' => ['employment_type' => $employmentType]];
        }

        // Education level filter
        if ($educationLevel !== null) {
            $termFilters[] = ['term' => ['education_level' => $educationLevel]];
        }

        // Build the final query
        $query = [];

        // Add text/term clauses as must for weighting
        if (!empty($textClause)) {
            $query['bool']['must'][] = [
                'bool' => [
                    'filter' => $termFilters,
                ],
            ];
        }

        // Add range filters as filter context
        if (!empty($termFilters)) {
            $query['bool']['filter'] = array_merge(
                $query['bool']['filter'] ?? [],
                $termFilters
            );
        }

        // Add vector similarity if we have skills (as proxy for embedding)
        // In production, this would use the actual embedding vector
        if (!empty($skills) && isset($query['bool'])) {
            // Simple approach: use match with boost
            $query['bool']['must'][] = [
                'match' => [
                    'skills' => [
                        'query' => implode(' ', $skills),
                    ],
                ],
            ];
        }

        // Add text search on resume/content
        if (!empty($textClause)) {
            if (!isset($query['bool'])) {
                $query['bool'] = [];
            }
            if (!isset($query['bool']['filter'])) {
                $query['bool']['filter'] = [];
            }
            $query['bool']['filter'][] = [
                'bool' => [
                    'should' => $textClause,
                    'minimum_match' => 1,
                ],
            ];
        }

        return $query;
    }

    /**
     * Format ES search results into application DTOs.
     *
     * @param array $hits Raw ES hit documents
     * @return array Formatted candidate summaries
     */
    protected function formatResults(array $hits): array
    {
        $results = [];

        foreach ($hits as $hit) {
            $source = $hit['_source'] ?? [];
            $score = $hit['_score'] ?? 1.0;

            $id = $source['id'] ?? ($hit['_id'] ?? '');
            $firstName = $source['first_name'] ?? '';
            $lastName = $source['last_name'] ?? '';
            $email = $source['email'] ?? '';
            $phone = $source['phone'] ?? '';
            $skills = $source['skills'] ?? [];
            $experienceYears = $source['experience_years'] ?? 0;
            $expectedSalary = $source['expected_salary'] ?? 0;
            $location = $source['location_name'] ?? ($source['location'] ?? '');
            $employmentType = $source['employment_type'] ?? '';
            $embedding = $source['embedding'] ?? null;

            $results[] = [
                'id' => $id,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'full_name' => $firstName . ' ' . $lastName,
                'email' => $email,
                'phone' => $phone,
                'skills' => $skills,
                'experience_years' => $experienceYears,
                'expected_salary' => $expectedSalary,
                'location' => $location,
                'employment_type' => $employmentType,
                'match_score' => round($score, 4),
                'embedding' => $embedding,
            ];
        }

        return $results;
    }

    /**
     * Search candidates by skill keywords only.
     *
     * @param array $skills Array of skill terms
     * @param int $limit Max results
     * @return array Formatted results
     */
    public function searchBySkills(array $skills, int $limit = 50): array
    {
        return $this->searchCandidates([
            'skills' => $skills,
            'limit' => $limit,
        ]);
    }

    /**
     * Search candidates by location.
     *
     * @param string $location City or region
     * @param int $limit Max results
     * @return array Formatted results
     */
    public function searchByLocation(string $location, int $limit = 50): array
    {
        return $this->searchCandidates([
            'location' => $location,
            'limit' => $limit,
        ]);
    }

    /**
     * Search candidates by salary range.
     *
     * @param int $min Minimum salary
     * @param int $max Maximum salary
     * @param int $limit Max results
     * @return array Formatted results
     */
    public function searchBySalary(int $min, int $max, int $limit = 50): array
    {
        return $this->searchCandidates([
            'salary_min' => $min,
            'salary_max' => $max,
            'limit' => $limit,
        ]);
    }

    /**
     * Search candidates by experience range.
     *
     * @param int $min Minimum years
     * @param int $max Maximum years
     * @param int $limit Max results
     * @return array Formatted results
     */
    public function searchByExperience(int $min, int $max, int $limit = 50): array
    {
        return $this->searchCandidates([
            'experience_min' => $min,
            'experience_max' => $max,
            'limit' => $limit,
        ]);
    }

    /**
     * Search candidates by employment type.
     *
     * @param string $type full_time, contract, internship, etc.
     * @param int $limit Max results
     * @return array Formatted results
     */
    public function searchByEmploymentType(string $type, int $limit = 50): array
    {
        return $this->searchCandidates([
            'employment_type' => $type,
            'limit' => $limit,
        ]);
    }

    /**
     * Get total candidate count.
     *
     * @return int Total document count
     */
    public function countCandidates(): int
    {
        $result = $this->client->search([
            'index' => $this->client->getClient()->getIndex(''),
            'body' => [
                'query' => ['match_all' => (object)[]],
                'size' => 0,
            ],
        ]);

        return $result['hits']['total']['value'] ?? 0;
    }

    /**
     * Get health status of the Elasticsearch cluster.
     *
     * @return array{status: string, nodes: int, shards: int}
     */
    public function health(): array
    {
        return $this->client->clusterHealth();
    }

    /**
     * Get dashboard statistics for the operations panel.
     *
     * @return array{total_candidates: int, total_jobs: int, avg_match_score: float, search_volume: int, elasticsearch_health: string, last_index_time: ?string, index_count: int}
     */
    public function getStats(): array
    {
        $health = $this->health();

        return [
            'total_candidates' => $this->countCandidates(),
            'total_jobs' => $this->countCandidates(),
            'avg_match_score' => 0.0,
            'search_volume' => 0,
            'elasticsearch_health' => $health['status'] ?? 'unknown',
            'last_index_time' => null,
            'index_count' => 1,
        ];
    }
}