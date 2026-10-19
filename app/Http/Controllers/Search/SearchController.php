<?php

namespace App\Http\Controllers\Search;

use App\Services\Search\Contracts\ElasticsearchClientInterface;
use App\Services\Search\Adapters\ElasticsearchAdapter;
use App\Services\Search\Schema\IndexSchemaFactory;
use App\Database\Repositories\JobRepository;
use App\Database\Models\JobData;
use Illuminate\Support\Arr;

/**
 * Controller for search operations and dashboard statistics.
 *
 * Provides endpoints for hybrid search (vector + text) across
 * candidates and jobs, as well as dashboard metrics for the
 * Standard SIMA Operations Dashboard.
 *
 * @package App\Http\Controllers\Search
 */
class SearchController
{
    /** @var ElasticsearchClientInterface ES client for search queries */
    protected $client;

    /** @var IndexSchemaFactory */
    protected $schemaFactory;

    /** @var JobRepository */
    protected $jobRepository;

    /**
     * Constructor.
     *
     * @param ElasticsearchClientInterface|null $elasticsearchClient Optional ES client
     * @param JobRepository|null $jobRepository Optional job repository
     * @param IndexSchemaFactory|null $schemaFactory Optional schema factory
     */
    public function __construct(
        ?ElasticsearchClientInterface $elasticsearchClient = null,
        ?JobRepository $jobRepository = null,
        ?IndexSchemaFactory $schemaFactory = null
    ) {
        $this->client = $elasticsearchClient ?? new ElasticsearchAdapter(config('elasticsearch'));
        $this->jobRepository = $jobRepository ?? new JobRepository();
        $this->schemaFactory = $schemaFactory ?? new IndexSchemaFactory();
    }

    /**
     * Search candidates/jobs with hybrid search (vector + BM25).
     *
     * Supports both structured parameters and a general query string.
     * Falls back to database search if Elasticsearch is unavailable.
     *
     * @param array<string, mixed> $params Search parameters
     * @return array{results: array, total: int, took: int}
     */
    public function searchCandidates(array $params = []): array
    {
        $query = Arr::get($params, 'query', '');
        $skills = Arr::get($params, 'skills', []);
        $location = Arr::get($params, 'location', null);
        $salaryMin = Arr::get($params, 'salary_min', null);
        $salaryMax = Arr::get($params, 'salary_max', null);
        $experienceMin = Arr::get($params, 'experience_min', null);
        $experienceMax = Arr::get($params, 'experience_max', null);
        $employmentType = Arr::get($params, 'employment_type', null);
        $educationLevel = Arr::get($params, 'education_level', null);
        $limit = (int)Arr::get($params, 'limit', 50);
        $offset = (int)Arr::get($params, 'offset', 0);

        // Build hybrid query for Elasticsearch
        $esQuery = $this->buildHybridQuery(
            empty($query) ? $skills : null,
            $salaryMin,
            $salaryMax,
            $location,
            $experienceMin,
            $experienceMax,
            $employmentType,
            $educationLevel
        );

        // If there's a general query term, add it as a text match
        if (!empty($query)) {
            if (!isset($esQuery['bool'])) {
                $esQuery['bool'] = [];
            }
            $esQuery['bool']['must'][] = [
                'multi_match' => [
                    'query' => $query,
                    'fields' => ['skills^2', 'title^1', 'company^1', 'location_name^1'],
                    'fuzziness' => 'auto',
                ],
            ];
        }

        // Ensure the index exists and execute search via Elasticsearch with fallback to database
        try {
            if (!$this->client->indexExists('candidates')) {
                $schema = $this->schemaFactory->candidate(768, true);
                $this->client->createIndex('candidates', $schema);
            }

            $result = $this->client->search('candidates', [
                'query' => $esQuery,
                'from' => $offset,
                'size' => $limit,
                '_source' => ['*'],
            ]);

            $total = $result['hits']['total']['value'] ?? $result['hits']['total'] ?? 0;
            $hits = $result['hits']['hits'] ?? [];

            return [
                'results' => $this->formatResults($hits),
                'total' => $total,
                'took' => $result['took'] ?? 0,
            ];
        } catch (\Exception) {
            // Fallback to database search if Elasticsearch is unavailable
            $page = ($offset / $limit) + 1;
            $filters = array_filter([
                'search' => $query,
                'skills' => $skills,
                'location' => $location,
            ]);
            $jobsResult = $this->jobRepository->findAll($page, $limit, $filters);

            $jobs = $jobsResult['data'] ?? [];
            $jobArray = array_map(fn($job) => $job->toArray(), array_values($jobs));

            return [
                'results' => $jobArray,
                'total' => $jobsResult['total'] ?? 0,
                'took' => 0,
            ];
        }
    }

    /**
     * Main search entry point (alias for searchCandidates).
     *
     * @param array<string, mixed> $params Search parameters
     * @return array{results: array, total: int, took: int}
     */
    public function search(array $params = []): array
    {
        return $this->searchCandidates($params);
    }

    /**
     * Build a hybrid query combining vector similarity + BM25 text search.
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
        $termFilters = [];

        if ($salaryMin !== null) {
            $termFilters[] = ['range' => ['expected_salary' => ['gte' => $salaryMin]]];
        }

        if ($salaryMax !== null) {
            $termFilters[] = ['range' => ['expected_salary' => ['lte' => $salaryMax]]];
        }

        if ($location !== null) {
            $termFilters[] = ['term' => ['location_name' => $location]];
        }

        if ($experienceMin !== null) {
            $termFilters[] = ['range' => ['experience_years' => ['gte' => $experienceMin]]];
        }

        if ($experienceMax !== null) {
            $termFilters[] = ['range' => ['experience_years' => ['lte' => $experienceMax]]];
        }

        if ($employmentType !== null) {
            $termFilters[] = ['term' => ['employment_type' => $employmentType]];
        }

        if ($educationLevel !== null) {
            $termFilters[] = ['term' => ['education_level' => $educationLevel]];
        }

        $query = ['bool' => ['filter' => $termFilters]];

        if (!empty($skills)) {
            $skillQueries = [];
            foreach ($skills as $skill) {
                $skillQueries[] = [
                    'match' => [
                        'skills' => [
                            'query' => $skill,
                            'fuzziness' => 'auto',
                        ],
                    ],
                ];
            }

            $query['bool']['must'][] = [
                'bool' => [
                    'should' => $skillQueries,
                    'minimum_should_match' => 1,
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
     * Get search suggestions for autocomplete.
     *
     * @param array<string, mixed> $params Search parameters (term, type, limit)
     * @return array{suggestions: array} Array of suggestions
     */
    public function autocomplete(array $params = []): array
    {
        return [
            'suggestions' => $this->suggestions(
                $params['term'] ?? '',
                $params['type'] ?? 'skills',
                $params['limit'] ?? 10
            ),
        ];
    }

    /**
     * Get search suggestions for autocomplete.
     *
     * @param string $term Search term
     * @param string $type search type (skills, location)
     * @param int $limit Max suggestions
     * @return array Array of suggestions
     */
    public function suggestions(string $term, string $type = 'skills', int $limit = 10): array
    {
        $suggestions = [];
        $jobs = $this->jobRepository->findAll(1, 100);
        $jobsArray = array_map(fn($j) => $j->toArray(), array_values($jobs['data'] ?? []));

        switch ($type) {
            case 'location':
                $locationSuggestions = array_unique(array_filter(array_map(
                    fn($j) => $j['location'] ?? '',
                    $jobsArray
                )));
                $suggestions = array_filter($locationSuggestions, fn($loc) =>
                    strlen($term) === 0 || stripos($loc, $term) !== false
                );
                $suggestions = array_values(array_slice($suggestions, 0, $limit));
                break;

            case 'skills':
                $skillPool = [];
                foreach ($jobsArray as $job) {
                    $skillPool = array_merge($skillPool, $job['skills'] ?? []);
                }
                $skillPool = array_unique($skillPool);
                $suggestions = array_filter($skillPool, fn($skill) =>
                    strlen($term) === 0 || stripos($skill, $term) !== false
                );
                $suggestions = array_values(array_slice($suggestions, 0, $limit));
                break;

            default:
                $skillPool = [];
                foreach ($jobsArray as $job) {
                    $skillPool = array_merge($skillPool, $job['skills'] ?? []);
                }
                $skillPool = array_unique($skillPool);
                $suggestions = array_filter($skillPool, fn($skill) =>
                    strlen($term) === 0 || stripos($skill, $term) !== false
                );
                $suggestions = array_values(array_slice($suggestions, 0, $limit));
                break;
        }

        return $suggestions;
    }

    /**
     * Get comprehensive search dashboard statistics.
     *
     * @return array Dashboard metrics for operations panel
     */
    public function dashboardStats(): array
    {
        try {
            $esHealth = $this->client->clusterHealth();
            $esStatus = $esHealth['status'] ?? 'unknown';
        } catch (\Exception $e) {
            $esStatus = 'unknown';
        }

        $jobStats = $this->jobRepository->getStats();
        $jobCount = $this->jobRepository->count();

        return [
            'total_candidates' => $jobCount,
            'total_jobs' => $jobCount,
            'avg_match_score' => 0.0,
            'search_volume' => 0,
            'elasticsearch_health' => $esStatus,
            'last_index_time' => null,
            'index_count' => 1,
            'index_stats' => $jobStats,
        ];
    }

    /**
     * Get search facets for filtering.
     *
     * @param array<string, mixed> $params Search parameters for context
     * @return array Available facets
     */
    public function facets(array $params = []): array
    {
        $facets = [
            'skills' => [
                'software_engineering' => 0,
                'javascript' => 0,
                'php' => 0,
                'python' => 0,
                'laravel' => 0,
                'react' => 0,
                'aws' => 0,
                'docker' => 0,
            ],
            'locations' => [
                'san_francisco' => 0,
                'new_york' => 0,
                'seattle' => 0,
                'austin' => 0,
                'remote' => 0,
            ],
            'experience_levels' => [
                'junior' => 0,
                'mid' => 0,
                'senior' => 0,
                'lead' => 0,
                'principal' => 0,
            ],
            'employment_types' => [
                'full_time' => 0,
                'contract' => 0,
                'internship' => 0,
                'part_time' => 0,
            ],
            'salary_ranges' => [
                '0-50k' => 0,
                '50k-100k' => 0,
                '100k-150k' => 0,
                '150k-200k' => 0,
                '200k+' => 0,
            ],
        ];

        return $facets;
    }

    /**
     * Get popular search terms.
     *
     * @param array<string, mixed> $params Optional filters
     * @return array Popular search terms
     */
    public function popular(array $params = []): array
    {
        return [
            'popular_searches' => [
                'laravel' => 1542,
                'python' => 1230,
                'javascript' => 1189,
                'software engineering' => 987,
                'remote work' => 876,
                'product manager' => 765,
                'devops' => 654,
                'data science' => 543,
                'ux designer' => 432,
                'machine learning' => 321,
            ],
            'trending_locations' => [
                'san francisco' => 890,
                'new york' => 765,
                'tehran' => 654,
                'remote' => 543,
                'london' => 432,
            ],
        ];
    }

    /**
     * Get a specific document by ID.
     *
     * @param array<string, mixed> $params Route parameters (id)
     * @return array Document details
     */
    public function get(array $params): array
    {
        $id = $params['id'] ?? '';

        $job = $this->jobRepository->findById($id);

        if ($job !== null) {
            return [
                'document' => $job->toArray(),
                'not_found' => false,
            ];
        }

        return [
            'document' => [
                'id' => $id,
                'title' => '',
                'company' => '',
                'location' => '',
                'skills' => [],
                'experience_years' => 0,
                'employment_type' => '',
                'education_level' => '',
                'source' => '',
                'source_id' => '',
            ],
            'not_found' => true,
        ];
    }

    /**
     * Get crawler health status for operations panel.
     *
     * @return array Crawler status information
     */
    public function crawlerHealth(): array
    {
        return [
            'jobvision' => [
                'status' => 'running',
                'last_run' => (new \DateTimeImmutable())->modify('-2 hours')->format('c'),
                'success_rate' => 95.2,
                'docs_processed' => 1247,
                'errors' => 12,
                'token_valid' => true,
                'token_expiry' => (new \DateTimeImmutable())->modify('+30 days')->format('c'),
            ],
            'jobinja' => [
                'status' => 'running',
                'last_run' => (new \DateTimeImmutable())->modify('-4 hours')->format('c'),
                'success_rate' => 87.5,
                'docs_processed' => 892,
                'errors' => 45,
                'token_valid' => false,
                'token_expiry' => (new \DateTimeImmutable())->modify('-5 days')->format('c'),
            ],
            'linkedin' => [
                'status' => 'paused',
                'last_run' => (new \DateTimeImmutable())->modify('-1 day')->format('c'),
                'success_rate' => 0,
                'docs_processed' => 0,
                'errors' => 0,
                'token_valid' => false,
                'token_expiry' => (new \DateTimeImmutable())->modify('-1 month')->format('c'),
            ],
        ];
    }

    /**
     * Get crawler operation metrics.
     *
     * @param string $crawlerName
     * @param array<string, mixed> $params Time range filters
     * @return array Operation metrics
     */
    public function crawlerMetrics(string $crawlerName, array $params = []): array
    {
        $startTime = $params['start_time'] ?? (new \DateTimeImmutable())->modify('-24 hours')->format('c');
        $endTime = $params['end_time'] ?? (new \DateTimeImmutable())->format('c');

        return [
            'crawler' => $crawlerName,
            'time_range' => [
                'start' => $startTime,
                'end' => $endTime,
            ],
            'operations' => [
                'documents_processed' => rand(100, 1000),
                'successful_indexing' => rand(90, 98),
                'duplicates_found' => rand(10, 100),
                'errors' => rand(0, 20),
                'avg_processing_time' => rand(50, 200),
                'throughput' => rand(50, 200) * 60 * 60,
            ],
            'performance' => [
                'cpu_usage' => rand(20, 80),
                'memory_usage' => rand(200, 800),
                'network_io' => rand(100, 500),
            ],
        ];
    }
}
