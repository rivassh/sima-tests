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
    /**
     * Fields searched by the free-text `q` clause, in priority order.
     *
     * @var list<string>
     */
    private const TEXT_FIELDS = [
        'full_name^3',
        'first_name^2',
        'last_name^2',
        'skills^2',
        'location_name',
        'resume',
        'email',
        'phone',
    ];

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
        $query = Arr::get($params, 'q', null);
        $query = is_string($query) ? trim($query) : null;
        $query = ($query === null || $query === '') ? null : $query;

        $skills = Arr::get($params, 'skills', []);
        $salaryMin = Arr::get($params, 'salary_min', null);
        $salaryMax = Arr::get($params, 'salary_max', null);
        $location = Arr::get($params, 'location', null);
        $experienceMin = Arr::get($params, 'experience_min', null);
        $experienceMax = Arr::get($params, 'experience_max', null);
        $employmentType = Arr::get($params, 'employment_type', null);
        $educationLevel = Arr::get($params, 'education_level', null);
        $statuses = Arr::get($params, 'statuses', []);
        $limit = Arr::get($params, 'limit', $this->defaultLimit);
        $offset = Arr::get($params, 'offset', 0);
        $sortBy = Arr::get($params, 'sort_by', 'relevance');
        $sortOrder = Arr::get($params, 'sort_order', 'desc');

        // Build hybrid query
        $body = $this->buildHybridQuery(
            $query,
            $skills,
            $salaryMin,
            $salaryMax,
            $location,
            $experienceMin,
            $experienceMax,
            $employmentType,
            $educationLevel,
            $statuses
        );

        // Execute search
        $result = $this->client->search(
            $this->getIndexName(),
            $this->buildSearchParams($body, $limit, $offset, $sortBy, $sortOrder)
        );

        return [
            'results' => $this->formatResults($result['hits']['hits'] ?? []),
            'total' => $result['hits']['total']['value'] ?? $result['hits']['total'] ?? 0,
            'took' => $result['took'] ?? 0,
            'facets' => $result['facets'] ?? null,
        ];
    }

    /**
     * Build a hybrid query combining BM25 text search over candidate fields
     * with structured term/range filters.
     *
     * @param string|null $query Free-text query
     * @param array $skills Skills to search for
     * @param int|null $salaryMin Minimum salary
     * @param int|null $salaryMax Maximum salary
     * @param string|null $location Location filter
     * @param int|null $experienceMin Minimum experience years
     * @param int|null $experienceMax Maximum experience years
     * @param string|null $employmentType Employment type
     * @param string|null $educationLevel Education level
     * @param array $statuses Candidate statuses to include
     * @return array Elasticsearch DSL query
     */
    protected function buildHybridQuery(
        ?string $query,
        array $skills,
        ?int $salaryMin,
        ?int $salaryMax,
        ?string $location,
        ?int $experienceMin,
        ?int $experienceMax,
        ?string $employmentType,
        ?string $educationLevel,
        array $statuses = []
    ): array {
        // Free-text / keyword clauses (OR-joined, at least one must match)
        $textClause = [];

        if ($query !== null) {
            $textClause[] = [
                'multi_match' => [
                    'query' => $query,
                    'fields' => self::TEXT_FIELDS,
                    'type' => 'best_fields',
                    'fuzziness' => 'AUTO',
                    'operator' => 'and',
                ],
            ];
        }

        if (!empty($skills)) {
            foreach ($skills as $skill) {
                $textClause[] = [
                    'match' => [
                        'skills' => [
                            'query' => $skill,
                            'fuzziness' => 'AUTO',
                            'operator' => 'and',
                        ],
                    ],
                ];
            }
        }

        // Structured filters (non-scoring)
        $termFilters = [];

        if ($salaryMin !== null || $salaryMax !== null) {
            $range = [];
            if ($salaryMin !== null) {
                $range['gte'] = $salaryMin;
            }
            if ($salaryMax !== null) {
                $range['lte'] = $salaryMax;
            }
            $termFilters[] = ['range' => ['expected_salary' => $range]];
        }

        if ($location !== null) {
            $termFilters[] = [
                'bool' => [
                    'should' => [
                        ['term' => ['location_name.keyword' => $location]],
                        ['match' => ['location_name' => ['query' => $location, 'operator' => 'and']]],
                    ],
                    'minimum_should_match' => 1,
                ],
            ];
        }

        if ($experienceMin !== null || $experienceMax !== null) {
            $range = [];
            if ($experienceMin !== null) {
                $range['gte'] = $experienceMin;
            }
            if ($experienceMax !== null) {
                $range['lte'] = $experienceMax;
            }
            $termFilters[] = ['range' => ['experience_years' => $range]];
        }

        if ($employmentType !== null) {
            $termFilters[] = ['term' => ['employment_type' => $employmentType]];
        }

        if ($educationLevel !== null) {
            $termFilters[] = ['term' => ['education_level' => $educationLevel]];
        }

        // Never surface archived candidates unless explicitly requested.
        if (empty($statuses)) {
            $termFilters[] = [
                'bool' => [
                    'should' => [
                        ['bool' => ['must_not' => ['exists' => ['field' => 'status']]]],
                        ['bool' => ['must_not' => ['term' => ['status' => 'archived']]]],
                    ],
                    'minimum_should_match' => 1,
                ],
            ];
        } else {
            $termFilters[] = ['terms' => ['status' => array_values($statuses)]];
        }

        $bool = ['filter' => $termFilters];

        if (!empty($textClause)) {
            $bool['must'] = [[
                'bool' => [
                    'should' => $textClause,
                    'minimum_should_match' => 1,
                ],
            ]];
        }

        return ['bool' => $bool];
    }

    /**
     * Resolve the Elasticsearch index name for candidate documents.
     *
     * Delegates to the client so the prefix logic lives in one place and the
     * name matches the one created by
     * {@see \App\Services\Search\IndexManager::createCandidatesIndex()}
     * (i.e. `sima_candidates`).
     *
     * @return string Fully-qualified index name
     */
    protected function getIndexName(): string
    {
        return $this->client->resolveIndex('candidates');
    }

    /**
     * Wrap the raw query DSL in the search request body and apply
     * pagination/sorting options the adapter expects.
     *
     * @param array<string, mixed> $query Elasticsearch query DSL
     * @param int $limit Page size
     * @param int $offset Page offset
     * @param string $sortBy Sort key (`relevance` maps to `_score`)
     * @param string $sortOrder `asc` or `desc`
     * @return array<string, mixed> Search request body
     */
    protected function buildSearchParams(array $query, int $limit, int $offset, string $sortBy, string $sortOrder): array
    {
        $body = [
            'query' => $query,
            'size' => max(0, $limit),
            'from' => max(0, $offset),
            'track_total_hits' => true,
        ];

        // Sorting on `_score` is meaningless for filter-only queries; fall back
        // to newest-first ordering, which is what the kanban board expects.
        if ($sortBy === 'relevance' && $this->hasScoringClause($query)) {
            $body['sort'] = ['_score' => ['order' => $sortOrder]];
        } elseif ($sortBy === 'relevance') {
            $body['sort'] = ['indexed_at' => ['order' => 'desc']];
        } else {
            $body['sort'] = [$sortBy => ['order' => $sortOrder]];
        }

        return $body;
    }

    /**
     * Determine whether the query contains a scoring (`must`/`should`) clause.
     *
     * @param array<string, mixed> $query
     * @return bool
     */
    protected function hasScoringClause(array $query): bool
    {
        $bool = $query['bool'] ?? [];

        return !empty($bool['must']) || !empty($bool['should']);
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
            $status = $source['status'] ?? 'applied';
            $educationLevel = $source['education_level'] ?? null;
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
                'education_level' => $educationLevel,
                'status' => $status,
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
        $result = $this->client->search(
            $this->getIndexName(),
            [
                'query' => ['match_all' => (object)[]],
                'size' => 0,
                'track_total_hits' => true,
            ]
        );

        return (int) ($result['hits']['total']['value'] ?? $result['hits']['total'] ?? 0);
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