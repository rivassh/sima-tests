<?php

namespace App\Services\Search\Schema;

/**
 * Factory for creating Elasticsearch index schemas.
 *
 * Generates mappings and settings for candidate indexing with:
 * - Persian Hazm BM25 analyzer for text search
 * - Dense vector field for embedding similarity search
 * - Multi-field text mapping for hybrid search
 *
 * @package App\Services\Search\Schema
 */
class IndexSchemaFactory
{
    /** @var array Default index settings */
    protected array $defaultSettings = [
        'number_of_shards' => 3,
        'number_of_replicas' => 1,
        'refresh_interval' => '1s',
    ];

    /**
     * Create the candidate index schema with Hebrew/Persian support.
     *
     * @param int $dimensions Vector embedding dimension count
     * @param bool $enablePersian Whether to enable Persian Hazm analyzer
     * @return array Schema settings and mappings for candidates index
     */
    public function candidate(int $dimensions = 768, bool $enablePersian = true): array
    {
        $settings = $this->defaultSettings;
        $settings['analysis'] = $this->buildAnalysisConfig($enablePersian);

        $mappings = [
            'properties' => [
                // Identifiers
                'id' => [
                    'type' => 'keyword',
                ],

                // Candidate info
                'first_name' => [
                    'type' => 'text',
                    'analyzer' => $enablePersian ? 'persian_hazm' : 'standard',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                            'ignore_above' => 256,
                        ],
                    ],
                ],

                'last_name' => [
                    'type' => 'text',
                    'analyzer' => $enablePersian ? 'persian_hazm' : 'standard',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                            'ignore_above' => 256,
                        ],
                    ],
                ],

                'full_name' => [
                    'type' => 'text',
                    'analyzer' => $enablePersian ? 'persian_hazm' : 'standard',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                            'ignore_above' => 256,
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
                    'type' => 'geo_point',
                ],

                'location_name' => [
                    'type' => 'text',
                    'analyzer' => $enablePersian ? 'persian_hazm' : 'standard',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                            'ignore_above' => 256,
                        ],
                    ],
                ],

                // Resume content
                'resume' => [
                    'type' => 'text',
                    'analyzer' => $enablePersian ? 'persian_hazm' : 'standard',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                            'ignore_above' => 256,
                        ],
                    ],
                ],

                // Structured fields
                'skills' => [
                    'type' => 'text',
                    'analyzer' => $enablePersian ? 'persian_hazm' : 'standard',
                    'fields' => [
                        'keyword' => [
                            'type' => 'keyword',
                            'ignore_above' => 256,
                        ],
                    ],
                ],

                'experience_years' => [
                    'type' => 'integer',
                ],

                'experience_level' => [
                    'type' => 'keyword',
                ],

                'expected_salary' => [
                    'type' => 'integer',
                ],

                'currency' => [
                    'type' => 'keyword',
                ],

                'employment_type' => [
                    'type' => 'keyword',
                ],

                'education_level' => [
                    'type' => 'keyword',
                ],

                // Kanban grouping + scoping
                'status' => [
                    'type' => 'keyword',
                ],

                'job_post_id' => [
                    'type' => 'integer',
                ],

                'created_at' => [
                    'type' => 'date',
                ],

                // Vector embeddings for similarity search
                'embedding' => [
                    'type' => 'dense_vector',
                    'dims' => $dimensions,
                    'index' => true,
                    'similarity' => 'cosine',
                ],

                // Source metadata
                'source' => [
                    'type' => 'keyword',
                ],

                'source_id' => [
                    'type' => 'keyword',
                ],

                'indexed_at' => [
                    'type' => 'date',
                ],

                // Raw document storage
                'raw_document' => [
                    'type' => 'object',
                    'enabled' => false,
                ],

                // Search boosting fields
                '_boost' => [
                    'type' => 'float',
                    'index' => false,
                ],
            ],
        ];

        return [
            'settings' => $settings,
            'mappings' => $mappings,
        ];
    }

    /**
     * Build the analysis configuration with Persian Hazm analyzer.
     *
     * @param bool $enabled Whether to enable Persian analysis
     * @return array Analyzer settings
     */
    protected function buildAnalysisConfig(bool $enabled): array
    {
        if (!$enabled) {
            return [];
        }

        return [
            'analyzer' => [
                'persian_hazm' => [
                    'type' => 'custom',
                    'tokenizer' => 'standard',
                    'filter' => [
                        'lowercase',
                        'persian_normalized',
                        'persian_stemmer',
                    ],
                    'char_filter' => [
                        'persian_char_filter',
                    ],
                ],
                'persian_hazm_index' => [
                    'type' => 'custom',
                    'tokenizer' => 'standard',
                    'filter' => [
                        'lowercase',
                        'persian_normalized',
                        'persian_stemmer',
                    ],
                    'char_filter' => [
                        'persian_char_filter',
                    ],
                ],
                'persian_hazm_search' => [
                    'type' => 'custom',
                    'tokenizer' => 'standard',
                    'filter' => [
                        'lowercase',
                        'persian_normalized',
                        'persian_stemmer',
                    ],
                    'char_filter' => [
                        'persian_char_filter',
                    ],
                ],
            ],
            'filter' => [
                'persian_stemmer' => [
                    'type' => 'stemmer',
                    'language' => 'persian',
                ],
                'persian_normalized' => [
                    'type' => 'icu_normalizer',
                ],
            ],
            'char_filter' => [
                'persian_char_filter' => [
                    'type' => 'mapping',
                    'mappings' => [
                        '۰ => 0',
                        '۱ => 1',
                        '۲ => 2',
                        '۳ => 3',
                        '۴ => 4',
                        '۵ => 5',
                        '۶ => 6',
                        '۷ => 7',
                        '۸ => 8',
                        '۹ => 9',
                        '٠ => 0',
                        '١ => 1',
                        '٢ => 2',
                        '٣ => 3',
                        '٤ => 4',
                        '٥ => 5',
                        '٦ => 6',
                        '٧ => 7',
                        '٨ => 8',
                        '٩ => 9',
                    ],
                ],
            ],
        ];
    }

    /**
     * Create a job posting index schema.
     *
     * @param int $dimensions Vector embedding dimension count
     * @return array Schema for job postings
     */
    public function jobPosting(int $dimensions = 768): array
    {
        $settings = $this->defaultSettings;
        $settings['analysis'] = $this->buildAnalysisConfig(true);

        return [
            'settings' => $settings,
            'mappings' => [
                'properties' => [
                    'id' => ['type' => 'keyword'],
                    'title' => [
                        'type' => 'text',
                        'analyzer' => 'persian_hazm',
                        'fields' => ['keyword' => ['type' => 'keyword', 'ignore_above' => 256]],
                    ],
                    'description' => [
                        'type' => 'text',
                        'analyzer' => 'persian_hazm',
                    ],
                    'requirements' => [
                        'type' => 'text',
                        'analyzer' => 'persian_hazm',
                    ],
                    'location' => ['type' => 'keyword'],
                    'location_geo' => ['type' => 'geo_point'],
                    'salary_min' => ['type' => 'integer'],
                    'salary_max' => ['type' => 'integer'],
                    'currency' => ['type' => 'keyword'],
                    'employment_type' => ['type' => 'keyword'],
                    'status' => ['type' => 'keyword'],
                    'posted_at' => ['type' => 'date'],
                    'embedding' => [
                        'type' => 'dense_vector',
                        'dims' => $dimensions,
                        'index' => true,
                        'similarity' => 'cosine',
                    ],
                ],
            ],
        ];
    }

    /**
     * Create an appraisal/benchmark scores index schema.
     *
     * @return array Schema for appraisal data
     */
    public function appraisal(): array
    {
        $settings = $this->defaultSettings;
        $settings['analysis'] = $this->buildAnalysisConfig(true);

        return [
            'settings' => $settings,
            'mappings' => [
                'properties' => [
                    'id' => ['type' => 'keyword'],
                    'employee_id' => ['type' => 'keyword'],
                    'position_id' => ['type' => 'keyword'],
                    'scores' => ['type' => 'float'],
                    'competency_scores' => ['type' => 'object'],
                    'reviewed_at' => ['type' => 'date'],
                    'reviewer_id' => ['type' => 'keyword'],
                ],
            ],
        ];
    }
}