<?php

return [

    /*
    |--------------------------------------------------------------------------
    | LLM Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for the LLM client used throughout the ســـیــمـا application.
    | This configuration is loaded from environment variables with sensible
    | defaults. The modular-mimo-adapter service provides the gateway
    | to OpenRouter and other LLM providers.
    |
    */

    // Default model to use for chat completions
    'default_model' => env('LLM_DEFAULT_MODEL', 'youse'),

    // Model alias mapping
    'model_aliases' => [
        'youse' => env('DEFAULT_MODEL', 'cohere/north-mini-code:free'),
        'mimo' => env('DEFAULT_MODEL', 'cohere/north-mini-code:free'),
    ],

    // Base URL for the LLM gateway service (modular-mimo-adapter)
    'base_url' => env('LLM_BASE_URL', 'http://localhost:8000'),

    // API key for the LLM gateway (corresponds to keys in modular-mimo-adapter)
    'api_key' => env('LLM_API_KEY', ''),

    // Request timeout in seconds
    'timeout' => env('LLM_TIMEOUT', 120),

    // Connection timeout in seconds
    'connect_timeout' => env('LLM_CONNECT_TIMEOUT', 10),

    // Default temperature for generation (0.0 - 1.0)
    'temperature' => env('LLM_TEMPERATURE', 0.7),

    // Default maximum tokens to generate
    'max_tokens' => env('LLM_MAX_TOKENS', 2048),

    // Whether to use streaming responses
    'stream' => env('LLM_STREAM', false),

    // Maximum retry attempts for failed requests
    'max_retries' => env('LLM_MAX_RETRIES', 3),

    // Cooldown in seconds between key rotations
    'key_cooldown' => env('LLM_KEY_COOLDOWN', 3600),

    // Daily request limit per key
    'daily_limit' => env('LLM_DAILY_LIMIT', 50),

    // Screening agent pipeline (task-wbs-021): when async, screen_candidate
    // dispatches ScreenCandidateJob (real LLM via LLMClientInterface ->
    // MimoAdapterClient) instead of running inline in the chat request.
    'screening' => [
        'async' => env('SCREENING_ASYNC', false),
        'queue' => env('SCREENING_QUEUE', 'default'),
    ],

];