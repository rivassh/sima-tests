<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Services\Search\Concerns\NormalizesElasticsearchResponses;

use Elastic\Elasticsearch\Client;

/**
 * Elasticsearch index management implementation.
 *
 * Handles creation and management of Elasticsearch indices including
 * Persian Hazm analyzer configuration and hybrid search mappings
 * (dense vector embeddings + BM25 text search).
 *
 * @package App\Services\Search
 */
class IndexManager implements IndexManagerInterface
{
    use NormalizesElasticsearchResponses;

    /** @var Client Elasticsearch client */
    protected Client $client;

    /** @var string Index prefix */
    protected string $indexPrefix;

    /**
     * Constructor.
     *
     * @param Client $client Elasticsearch client instance
     * @param string $indexPrefix Index prefix for all ســـیــمـا indices
     */
    public function __construct(Client $client, string $indexPrefix = 'sima_')
    {
        $this->client = $client;
        $this->indexPrefix = $indexPrefix;
    }

    /**
     * {@inheritdoc}
     */
    public function createIndex(string $indexName, array $mapping, array $settings = []): array
    {
        $fullIndexName = $this->indexPrefix . $indexName;

        $params = [
            'index' => $fullIndexName,
            'body' => array_filter([
                'mappings' => $mapping,
                'settings' => $settings,
            ], static fn ($value): bool => $value !== []),
        ];

        try {
            $response = $this->client->indices()->create($params);

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                "Failed to create index '{$fullIndexName}': {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function indexExists(string $indexName): bool
    {
        $fullIndexName = $this->indexPrefix . $indexName;

        try {
            $response = $this->client->indices()->exists([
                'index' => $fullIndexName,
            ]);

            return $this->toSearchBool($response);
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function deleteIndex(string $indexName): array
    {
        $fullIndexName = $this->indexPrefix . $indexName;

        try {
            $response = $this->client->indices()->delete([
                'index' => $fullIndexName,
            ]);

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                "Failed to delete index '{$fullIndexName}': {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function updateMapping(string $indexName, array $mapping): array
    {
        $fullIndexName = $this->indexPrefix . $indexName;

        try {
            $response = $this->client->indices()->putMapping([
                'index' => $fullIndexName,
                'body' => $mapping,
            ]);

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                "Failed to update mapping for index '{$fullIndexName}': {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getMapping(string $indexName): array
    {
        $fullIndexName = $this->indexPrefix . $indexName;

        try {
            $response = $this->client->indices()->getMapping([
                'index' => $fullIndexName,
            ]);

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException(
                "Failed to get mapping for index '{$fullIndexName}': {$e->getMessage()}",
                $e->getCode(),
                $e
            );
        }
    }

    /**
     * {@inheritdoc}
     */
    public function createCandidatesIndex(): array
    {
        $indexName = 'candidates';

        if ($this->indexExists($indexName)) {
            return [
                'acknowledged' => true,
                'message' => "Index '{$this->indexPrefix}{$indexName}' already exists",
            ];
        }

        $mapping = $this->getCandidatesMapping();
        $settings = $this->getCandidatesSettings();

        return $this->createIndex($indexName, $mapping, $settings);
    }

    /**
     * {@inheritdoc}
     */
    public function createAllIndices(): array
    {
        $results = [];

        // Candidates index - talent acquisition search
        $results['candidates'] = $this->createCandidatesIndex();

        // Jobs index - job listings search
        $results['jobs'] = $this->createJobsIndex();

        // Organizations index - company profiles
        $results['organizations'] = $this->createOrganizationsIndex();

        return $results;
    }

    /**
     * Get the candidates index mapping with Persian Hazm analyzer and vector support.
     *
     * @return array<string, mixed> Candidates mapping definition
     */
    protected function getCandidatesMapping(): array
    {
        return [
            'properties' => [
                'candidate_id' => [
                    'type' => 'keyword',
                ],
                'full_name' => [
                    'type' => 'text',
                    'analyzer' => 'persian_analyzer',
                    'search_analyzer' => 'persian_analyzer',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                        ],
                        'suggest' => [
                            'type' => 'completion',
                            'analyzer' => 'persian_analyzer',
                        ],
                    ],
                ],
                'email' => [
                    'type' => 'keyword',
                ],
                'phone' => [
                    'type' => 'keyword',
                ],
                'location' => [
                    'type' => 'keyword',
                ],
                'city' => [
                    'type' => 'keyword',
                ],
                'country' => [
                    'type' => 'keyword',
                ],
                'skills' => [
                    'type' => 'text',
                    'analyzer' => 'persian_analyzer',
                    'search_analyzer' => 'persian_analyzer',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                        ],
                    ],
                ],
                'experience_years' => [
                    'type' => 'integer',
                ],
                'salary_expected' => [
                    'type' => 'integer',
                ],
                'salary_currency' => [
                    'type' => 'keyword',
                ],
                'education_level' => [
                    'type' => 'keyword',
                ],
                'job_title' => [
                    'type' => 'text',
                    'analyzer' => 'persian_analyzer',
                    'search_analyzer' => 'persian_analyzer',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                        ],
                    ],
                ],
                'summary' => [
                    'type' => 'text',
                    'analyzer' => 'persian_analyzer',
                    'search_analyzer' => 'persian_analyzer',
                ],
                'work_experience' => [
                    'type' => 'nested',
                    'properties' => [
                        'company' => [
                            'type' => 'text',
                            'analyzer' => 'persian_analyzer',
                        ],
                        'position' => [
                            'type' => 'text',
                            'analyzer' => 'persian_analyzer',
                        ],
                        'start_date' => [
                            'type' => 'date',
                        ],
                        'end_date' => [
                            'type' => 'date',
                        ],
                        'description' => [
                            'type' => 'text',
                            'analyzer' => 'persian_analyzer',
                        ],
                    ],
                ],
                'education' => [
                    'type' => 'nested',
                    'properties' => [
                        'institution' => [
                            'type' => 'text',
                            'analyzer' => 'persian_analyzer',
                        ],
                        'degree' => [
                            'type' => 'keyword',
                        ],
                        'field_of_study' => [
                            'type' => 'text',
                            'analyzer' => 'persian_analyzer',
                        ],
                        'graduation_date' => [
                            'type' => 'date',
                        ],
                    ],
                ],
                'certifications' => [
                    'type' => 'text',
                    'analyzer' => 'persian_analyzer',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                        ],
                    ],
                ],
                'languages' => [
                    'type' => 'nested',
                    'properties' => [
                        'language' => [
                            'type' => 'keyword',
                        ],
                        'proficiency' => [
                            'type' => 'keyword',
                        ],
                    ],
                ],
                'embedding' => [
                    'type' => 'dense_vector',
                    'dims' => 384,
                    'index' => true,
                    'similarity' => 'cosine',
                ],
                'status' => [
                    'type' => 'keyword',
                ],
                'source' => [
                    'type' => 'keyword',
                ],
                'source_url' => [
                    'type' => 'keyword',
                ],
                'crawled_at' => [
                    'type' => 'date',
                ],
                'created_at' => [
                    'type' => 'date',
                ],
                'updated_at' => [
                    'type' => 'date',
                ],
            ],
        ];
    }

    /**
     * Get the candidates index settings with Persian Hazm analyzer.
     *
     * @return array<string, mixed> Settings definition
     */
    protected function getCandidatesSettings(): array
    {
        return [
            'number_of_shards' => 1,
            'number_of_replicas' => 0,
            'analysis' => [
                'analyzer' => [
                    'persian_analyzer' => [
                        'type' => 'custom',
                        'tokenizer' => 'standard',
                        'char_filter' => [
                            'persian_char_filter',
                        ],
                        'filter' => [
                            'lowercase',
                            'persian_normalization',
                            'persian_stemmer',
                            'stopwords',
                        ],
                    ],
                ],
                'char_filter' => [
                    'persian_char_filter' => [
                        'type' => 'mapping',
                        'mappings' => [
                            'ك => ک',
                            'ي => ی',
                            'ؤ => ی',
                            'ئ => ی',
                            'أ => ا',
                            'إ => ا',
                            'آ => ا',
                            'ة => ه',
                        ],
                    ],
                ],
                'filter' => [
                    'persian_normalization' => [
                        'type' => 'word_delimiter',
                        'preserve_original' => true,
                    ],
                    'persian_stemmer' => [
                        'type' => 'stemmer',
                        'name' => 'persian',
                    ],
                    'stopwords' => [
                        'type' => 'stop',
                        'stopwords' => [
                            'و', 'در', 'به', 'از', 'که', 'این', 'آن', 'را', 'است', '부에',
                            'یا', 'با', 'برای', 'بر', 'از', 'هم', 'ما', 'شما', 'او',
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Get the jobs index mapping.
     *
     * @return array<string, mixed> Jobs mapping definition
     */
    protected function getJobsMapping(): array
    {
        return [
            'properties' => [
                'job_id' => [
                    'type' => 'keyword',
                ],
                'title' => [
                    'type' => 'text',
                    'analyzer' => 'persian_analyzer',
                    'search_analyzer' => 'persian_analyzer',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                        ],
                        'suggest' => [
                            'type' => 'completion',
                            'analyzer' => 'persian_analyzer',
                        ],
                    ],
                ],
                'company' => [
                    'type' => 'keyword',
                ],
                'location' => [
                    'type' => 'keyword',
                ],
                'city' => [
                    'type' => 'keyword',
                ],
                'country' => [
                    'type' => 'keyword',
                ],
                'description' => [
                    'type' => 'text',
                    'analyzer' => 'persian_analyzer',
                    'search_analyzer' => 'persian_analyzer',
                ],
                'requirements' => [
                    'type' => 'text',
                    'analyzer' => 'persian_analyzer',
                    'search_analyzer' => 'persian_analyzer',
                ],
                'skills_required' => [
                    'type' => 'keyword',
                ],
                'experience_min_years' => [
                    'type' => 'integer',
                ],
                'salary_min' => [
                    'type' => 'integer',
                ],
                'salary_max' => [
                    'type' => 'integer',
                ],
                'salary_currency' => [
                    'type' => 'keyword',
                ],
                'job_type' => [
                    'type' => 'keyword',
                ],
                'experience_level' => [
                    'type' => 'keyword',
                ],
                'education_required' => [
                    'type' => 'keyword',
                ],
                'employment_type' => [
                    'type' => 'keyword',
                ],
                'remote_allowed' => [
                    'type' => 'boolean',
                ],
                'status' => [
                    'type' => 'keyword',
                ],
                'source' => [
                    'type' => 'keyword',
                ],
                'source_url' => [
                    'type' => 'keyword',
                ],
                'crawled_at' => [
                    'type' => 'date',
                ],
                'created_at' => [
                    'type' => 'date',
                ],
                'updated_at' => [
                    'type' => 'date',
                ],
                'embedding' => [
                    'type' => 'dense_vector',
                    'dims' => 384,
                    'index' => true,
                    'similarity' => 'cosine',
                ],
            ],
        ];
    }

    /**
     * Get the jobs index settings.
     *
     * @return array<string, mixed> Jobs settings definition
     */
    protected function getJobsSettings(): array
    {
        return $this->getCandidatesSettings();
    }

    /**
     * Create the jobs index.
     *
     * @return array<string, mixed> Create index response
     */
    protected function createJobsIndex(): array
    {
        $indexName = 'jobs';

        if ($this->indexExists($indexName)) {
            return [
                'acknowledged' => true,
                'message' => "Index '{$this->indexPrefix}{$indexName}' already exists",
            ];
        }

        $mapping = $this->getJobsMapping();
        $settings = $this->getJobsSettings();

        return $this->createIndex($indexName, $mapping, $settings);
    }

    /**
     * Get the organizations index mapping.
     *
     * @return array<string, mixed> Organizations mapping definition
     */
    protected function getOrganizationsMapping(): array
    {
        return [
            'properties' => [
                'org_id' => [
                    'type' => 'keyword',
                ],
                'name' => [
                    'type' => 'text',
                    'analyzer' => 'persian_analyzer',
                    'search_analyzer' => 'persian_analyzer',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                        ],
                    ],
                ],
                'description' => [
                    'type' => 'text',
                    'analyzer' => 'persian_analyzer',
                    'search_analyzer' => 'persian_analyzer',
                ],
                'industry' => [
                    'type' => 'keyword',
                ],
                'location' => [
                    'type' => 'keyword',
                ],
                'city' => [
                    'type' => 'keyword',
                ],
                'country' => [
                    'type' => 'keyword',
                ],
                'size' => [
                    'type' => 'keyword',
                ],
                'website' => [
                    'type' => 'keyword',
                ],
                'status' => [
                    'type' => 'keyword',
                ],
                'created_at' => [
                    'type' => 'date',
                ],
                'updated_at' => [
                    'type' => 'date',
                ],
            ],
        ];
    }

    /**
     * Get the organizations index settings.
     *
     * @return array<string, mixed> Organizations settings definition
     */
    protected function getOrganizationsSettings(): array
    {
        return $this->getCandidatesSettings();
    }

    /**
     * Create the organizations index.
     *
     * @return array<string, mixed> Create index response
     */
    protected function createOrganizationsIndex(): array
    {
        $indexName = 'organizations';

        if ($this->indexExists($indexName)) {
            return [
                'acknowledged' => true,
                'message' => "Index '{$this->indexPrefix}{$indexName}' already exists",
            ];
        }

        $mapping = $this->getOrganizationsMapping();
        $settings = $this->getOrganizationsSettings();

        return $this->createIndex($indexName, $mapping, $settings);
    }
}