<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Services\Search\Concerns\NormalizesElasticsearchResponses;

use Elastic\Elasticsearch\Client;
use App\Services\Search\IndexManager;

/**
 * Elasticsearch-based candidate search service.
 *
 * Implements CQRS read-side search operations for candidate data using
 * Elasticsearch 8 with hybrid search (BM25 text + vector embeddings),
 * Persian Hazm analyzer for RTL language support, and advanced filtering.
 *
 * @package App\Services\Search
 */
class CandidateSearchService implements CandidateSearchInterface
{
    use NormalizesElasticsearchResponses;

    /** @var Client Elasticsearch client */
    protected Client $client;

    /** @var IndexManager Index manager for index operations */
    protected IndexManager $indexManager;

    /** @var string Index name for candidates */
    protected string $indexName;

    /**
     * Constructor.
     *
     * @param Client $client Elasticsearch client instance
     * @param IndexManager $indexManager Index manager instance
     * @param string $indexPrefix Index prefix (from config)
     */
    public function __construct(Client $client, IndexManager $indexManager, string $indexPrefix = 'sima_')
    {
        $this->client = $client;
        $this->indexManager = $indexManager;
        $this->indexName = $indexPrefix . 'candidates';
    }

    /**
     * {@inheritdoc}
     */
    public function indexCandidate(array $document, ?string $id = null): array
    {
        $params = [
            'index' => $this->indexName,
            'body' => $document,
        ];

        if ($id !== null) {
            $params['id'] = $id;
        }

        try {
            $response = $this->client->index($params);

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                "Failed to index candidate: {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function indexCandidatesBulk(array $documents): array
    {
        $bulkBody = [];

        foreach ($documents as $doc) {
            // Add index operation metadata
            $bulkBody[] = [
                'index' => [
                    '_index' => $this->indexName,
                    '_id' => $doc['candidate_id'] ?? null,
                ],
            ];
            $bulkBody[] = $doc;
        }

        try {
            $response = $this->client->bulk([
                'body' => $bulkBody,
                'refresh' => true,
            ]);

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                "Failed to bulk index candidates: {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function searchCandidates(array $searchParams): array
    {
        // Extract parameters with defaults
        $query = $searchParams['query'] ?? '';
        $filters = $searchParams['filters'] ?? [];
        $from = $searchParams['from'] ?? 0;
        $size = $searchParams['size'] ?? 10;
        $sort = $searchParams['sort'] ?? ['_score' => ['order' => 'desc']];
        $useVector = $searchParams['use_vector'] ?? true;
        $vectorField = $searchParams['vector_field'] ?? 'embedding';
        $queryVector = $searchParams['query_vector'] ?? null;
        $aggs = $searchParams['aggs'] ?? [];

        // Build the search query
        $searchBody = [
            'from' => $from,
            'size' => $size,
            'sort' => $sort,
        ];

        // Build query section
        $queryClauses = [];

        // Text query (BM25) if we have a text query
        if ($query !== '') {
            $queryClauses[] = [
                'multi_match' => [
                    'query' => $query,
                    'fields' => [
                        'full_name^3',
                        'job_title^2',
                        'skills^2',
                        'summary',
                    ],
                    'analyzer' => 'persian_analyzer',
                    'type' => 'best_fields',
                ],
            ];
        }

        // Vector similarity search if we have a query vector
        if ($useVector && $queryVector !== null && is_array($queryVector)) {
            $queryClauses[] = [
                'knn' => [
                    'field' => $vectorField,
                    'query_vector' => $queryVector,
                    'k' => 10,
                    'num_candidates' => 100,
                ],
            ];
        }

        // Build filter section
        $filterClauses = [];

        // Skills filter
        if (isset($filters['skills']) && is_array($filters['skills'])) {
            $filterClauses[] = [
                'terms' => [
                    'skills' => $filters['skills'],
                ],
            ];
        }

        // Location filter
        if (isset($filters['location'])) {
            $filterClauses[] = [
                'term' => [
                    'location' => $filters['location'],
                ],
            ];
        }

        // City filter
        if (isset($filters['city'])) {
            $filterClauses[] = [
                'term' => [
                    'city' => $filters['city'],
                ],
            ];
        }

        // Country filter
        if (isset($filters['country'])) {
            $filterClauses[] = [
                'term' => [
                    'country' => $filters['country'],
                ],
            ];
        }

        // Experience range filter
        if (isset($filters['experience_min']) || isset($filters['experience_max'])) {
            $rangeFilter = [];
            if (isset($filters['experience_min'])) {
                $rangeFilter['gte'] = $filters['experience_min'];
            }
            if (isset($filters['experience_max'])) {
                $rangeFilter['lte'] = $filters['experience_max'];
            }
            if (!empty($rangeFilter)) {
                $filterClauses[] = [
                    'range' => [
                        'experience_years' => $rangeFilter,
                    ],
                ];
            }
        }

        // Salary range filter
        if (isset($filters['salary_min']) || isset($filters['salary_max'])) {
            $rangeFilter = [];
            if (isset($filters['salary_min'])) {
                $rangeFilter['gte'] = $filters['salary_min'];
            }
            if (isset($filters['salary_max'])) {
                $rangeFilter['lte'] = $filters['salary_max'];
            }
            if (!empty($rangeFilter)) {
                $filterClauses[] = [
                    'range' => [
                        'salary_expected' => $rangeFilter,
                    ],
                ];
            }
        }

        // Salary currency filter
        if (isset($filters['salary_currency'])) {
            $filterClauses[] = [
                'term' => [
                    'salary_currency' => $filters['salary_currency'],
                ],
            ];
        }

        // Education level filter
        if (isset($filters['education_level'])) {
            $filterClauses[] = [
                'term' => [
                    'education_level' => $filters['education_level'],
                ],
            ];
        }

        // Status filter
        if (isset($filters['status'])) {
            $filterClauses[] = [
                'term' => [
                    'status' => $filters['status'],
                ],
            ];
        }

        // Source filter
        if (isset($filters['source'])) {
            $filterClauses[] = [
                'term' => [
                    'source' => $filters['source'],
                ],
            ];
        }

        // Build final query
        if (empty($queryClauses) && empty($filterClauses) && empty($queryClauses)) {
            // Match all if no query or filters
            $searchBody['query'] = [
                'match_all' => new \stdClass(),
            ];
        } else {
            $boolQuery = [];

            if (!empty($queryClauses)) {
                if (count($queryClauses) === 1) {
                    $boolQuery['should'] = $queryClauses[0];
                } else {
                    $boolQuery['should'] = $queryClauses;
                }
                $boolQuery['minimum_should_match'] = 1;
            }

            if (!empty($filterClauses)) {
                $boolQuery['filter'] = $filterClauses;
            }

            $searchBody['query'] = [
                'bool' => $boolQuery,
            ];
        }

        // Add aggregations if specified
        if (!empty($aggs)) {
            $searchBody['aggs'] = $aggs;
        }

        // Add highlight
        $searchBody['highlight'] = [
            'fields' => [
                'full_name' => new \stdClass(),
                'job_title' => new \stdClass(),
                'skills' => new \stdClass(),
                'summary' => new \stdClass(),
            ],
            'pre_tags' => ['<mark>'],
            'post_tags' => ['</mark>'],
        ];

        try {
            $response = $this->client->search([
                'index' => $this->indexName,
                'body' => $searchBody,
            ]);

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                "Failed to search candidates: {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getCandidate(string $candidateId): ?array
    {
        try {
            $response = $this->client->get([
                'index' => $this->indexName,
                'id' => $candidateId,
                '_source' => true,
            ]);

            $result = $this->toSearchArray($response);

            return $result['_source'] ?? null;
        } catch (\Exception $e) {
            // If not found, Elasticsearch throws a Missing404Exception
            if ($e instanceof \Elasticsearch\Common\Exceptions\Missing404Exception) {
                return null;
            }

            throw new \RuntimeException(
                "Failed to get candidate {$candidateId}: {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function deleteCandidate(string $candidateId): array
    {
        try {
            $response = $this->client->delete([
                'index' => $this->indexName,
                'id' => $candidateId,
                'refresh' => true,
            ]);

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                "Failed to delete candidate {$candidateId}: {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function refreshIndex(): array
    {
        try {
            $response = $this->client->indices()->refresh([
                'index' => $this->indexName,
            ]);

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                "Failed to refresh index {$this->indexName}: {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getSuggestions(string $prefix, int $limit = 10): array
    {
        if ($prefix === '') {
            return [];
        }

        try {
            $response = $this->client->search([
                'index' => $this->indexName,
                'body' => [
                    'size' => $limit,
                    '_source' => ['full_name'],
                    'suggest' => [
                        'candidate-suggest' => [
                            'prefix' => $prefix,
                            'completion' => [
                                'field' => 'full_name.suggest',
                                'skip_duplicates' => true,
                            ],
                        ],
                    ],
                ],
            ]);

            $result = $this->toSearchArray($response);
            $suggestions = [];

            if (isset($result['suggest']['candidate-suggest'][0]['options'])) {
                foreach ($result['suggest']['candidate-suggest'][0]['options'] as $option) {
                    $suggestions[] = $option['_source']['full_name'];
                }
            }

            return $suggestions;
        } catch (\Exception $e) {
            throw new \RuntimeException(
                "Failed to get suggestions for prefix '{$prefix}': {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }
}