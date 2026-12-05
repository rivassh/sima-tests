<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Elasticsearch Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for Elasticsearch 8 search integration.
    | Provides hybrid search capabilities with Persian Hazm analyzer
    | for RTL language support and dense vector embeddings for semantic search.
    |
    */

    // Elasticsearch hosts (comma-separated or array)
    'hosts' => explode(',', env('ELASTICSEARCH_HOSTS', 'http://localhost:9200')),

    // Authentication credentials
    'username' => env('ELASTICSEARCH_USERNAME'),
    'password' => env('ELASTICSEARCH_PASSWORD'),
    'api_key' => env('ELASTICSEARCH_API_KEY'),

    // SSL/TLS configuration
    'ca_info' => env('ELASTICSEARCH_CA_INFO'),
    'verify_certs' => filter_var(env('ELASTICSEARCH_VERIFY_CERTS', 'true'), FILTER_VALIDATE_BOOLEAN),

    // Network timeouts
    'timeout' => (int) env('ELASTICSEARCH_TIMEOUT', '30'),
    'connection_timeout' => (int) env('ELASTICSEARCH_CONNECTION_TIMEOUT', '10'),
    'retries' => (int) env('ELASTICSEARCH_RETRIES', '3'),

    // Index naming
    'index_prefix' => env('ELASTICSEARCH_INDEX_PREFIX', 'sima_'),

    // Keep `sima_candidates` in sync with the `candidates` table via
    // {@see \App\Observers\CandidateObserver}. Failures are logged, never raised.
    'sync_enabled' => filter_var(env('ELASTICSEARCH_SYNC_ENABLED', 'true'), FILTER_VALIDATE_BOOLEAN),

    // Candidate index settings
    'candidate_index' => [
        'name' => 'candidates',
        'settings' => [
            'number_of_shards' => 1,
            'number_of_replicas' => 0,
        ],
    ],

    // Job index settings
    'job_index' => [
        'name' => 'jobs',
        'settings' => [
            'number_of_shards' => 1,
            'number_of_replicas' => 0,
        ],
    ],

    // Default search options
    'search' => [
        'default_size' => (int) env('ELASTICSEARCH_DEFAULT_SIZE', '50'),
        'max_size' => (int) env('ELASTICSEARCH_MAX_SIZE', '1000'),
        'default_sort' => ['_score' => ['order' => 'desc']],
    ],

    // Vector embedding dimensions (configurable per model)
    'vector_dimensions' => (int) env('VECTOR_DIMENSIONS', '384'),

    // Default analyzer for Persian text
    'analyzer' => [
        'type' => 'custom',
        'tokenizer' => 'standard',
        'filter' => [
            'lowercase',
            'persian_normalization',
            'persian_stemmer',
            'stopwords',
        ],
    ],
];