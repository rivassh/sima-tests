<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Services\Search\Concerns\NormalizesElasticsearchResponses;

use Elastic\Elasticsearch\Client;

/**
 * Job search service for Elasticsearch job index.
 *
 * Implements search operations for job listings with filtering
 * by location, salary, job type, and experience level.
 *
 * @package App\Services\Search
 */
class JobSearchService
{
    use NormalizesElasticsearchResponses;

    /** @var Client Elasticsearch client */
    protected Client $client;

    /** @var string Index name for jobs */
    protected string $indexName;

    /**
     * Constructor.
     *
     * @param Client $client Elasticsearch client instance
     * @param string $indexPrefix Index prefix (from config)
     */
    public function __construct(Client $client, string $indexPrefix = 'sima_')
    {
        $this->client = $client;
        $this->indexName = $indexPrefix . 'jobs';
    }

    /**
     * Index a job document.
     *
     * @param array<string, mixed> $document Job document to index
     * @param string|null $id Optional document ID
     * @return array<string, mixed> Index response
     */
    public function indexJob(array $document, ?string $id = null): array
    {
        $params = [
            'index' => $this->indexName,
            'body' => $document,
        ];

        if ($id !== null) {
            $params['id'] = $id;
        }

        return (array)$this->client->index($params);
    }

    /**
     * Search jobs with filtering.
     *
     * @param array<string, mixed> $searchParams Search parameters
     * @return array<string, mixed> Search results
     */
    public function searchJobs(array $searchParams): array
    {
        $query = $searchParams['query'] ?? '';
        $filters = $searchParams['filters'] ?? [];
        $from = $searchParams['from'] ?? 0;
        $size = $searchParams['size'] ?? 10;
        $sort = $searchParams['sort'] ?? ['_score' => ['order' => 'desc']];

        $searchBody = [
            'from' => $from,
            'size' => $size,
            'sort' => $sort,
        ];

        $queryClauses = [];

        if ($query !== '') {
            $queryClauses[] = [
                'multi_match' => [
                    'query' => $query,
                    'fields' => [
                        'title^3',
                        'company^2',
                        'description',
                        'requirements',
                        'skills_required',
                    ],
                    'analyzer' => 'persian_analyzer',
                ],
            ];
        }

        $filterClauses = [];

        if (isset($filters['location'])) {
            $filterClauses[] = ['term' => ['location' => $filters['location']]];
        }

        if (isset($filters['city'])) {
            $filterClauses[] = ['term' => ['city' => $filters['city']]];
        }

        if (isset($filters['job_type'])) {
            $filterClauses[] = ['term' => ['job_type' => $filters['job_type']]];
        }

        if (isset($filters['experience_level'])) {
            $filterClauses[] = ['term' => ['experience_level' => $filters['experience_level']]];
        }

        if (isset($filters['employment_type'])) {
            $filterClauses[] = ['term' => ['employment_type' => $filters['employment_type']]];
        }

        if (isset($filters['remote_allowed'])) {
            $filterClauses[] = ['term' => ['remote_allowed' => $filters['remote_allowed']]];
        }

        if (isset($filters['salary_min']) || isset($filters['salary_max'])) {
            $rangeFilter = [];
            if (isset($filters['salary_min'])) {
                $rangeFilter['gte'] = $filters['salary_min'];
            }
            if (isset($filters['salary_max'])) {
                $rangeFilter['lte'] = $filters['salary_max'];
            }
            $filterClauses[] = ['range' => ['salary_min' => $rangeFilter]];
        }

        if (isset($filters['status'])) {
            $filterClauses[] = ['term' => ['status' => $filters['status']]];
        }

        if (isset($filters['source'])) {
            $filterClauses[] = ['term' => ['source' => $filters['source']]];
        }

        if (empty($queryClauses) && empty($filterClauses)) {
            $searchBody['query'] = ['match_all' => new \stdClass()];
        } else {
            $boolQuery = [];

            if (!empty($queryClauses)) {
                $boolQuery['should'] = $queryClauses;
                $boolQuery['minimum_should_match'] = 1;
            }

            if (!empty($filterClauses)) {
                $boolQuery['filter'] = $filterClauses;
            }

            $searchBody['query'] = ['bool' => $boolQuery];
        }

        $searchBody['highlight'] = [
            'fields' => [
                'title' => new \stdClass(),
                'company' => new \stdClass(),
                'description' => new \stdClass(),
            ],
            'pre_tags' => ['<mark>'],
            'post_tags' => ['</mark>'],
        ];

        return (array)$this->client->search([
            'index' => $this->indexName,
            'body' => $searchBody,
        ]);
    }

    /**
     * Get job suggestions (autocomplete).
     *
     * @param string $prefix Search prefix
     * @param int $limit Maximum suggestions
     * @return array<string> List of suggestions
     */
    public function getSuggestions(string $prefix, int $limit = 10): array
    {
        if ($prefix === '') {
            return [];
        }

        $response = $this->client->search([
            'index' => $this->indexName,
            'body' => [
                'size' => $limit,
                '_source' => ['title'],
                'suggest' => [
                    'job-suggest' => [
                        'prefix' => $prefix,
                        'completion' => [
                            'field' => 'title.suggest',
                            'skip_duplicates' => true,
                        ],
                    ],
                ],
            ],
        ]);

        $result = $this->toSearchArray($response);
        $suggestions = [];

        if (isset($result['suggest']['job-suggest'][0]['options'])) {
            foreach ($result['suggest']['job-suggest'][0]['options'] as $option) {
                $suggestions[] = $option['_source']['title'];
            }
        }

        return $suggestions;
    }
}