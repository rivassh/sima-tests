<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

'jobvision' => [
        'source_key' => env('JOBVISION_SOURCE_KEY', 'jobvision'),
        'corpus_key' => env('JOBVISION_CORPUS_KEY', 'job_posts'),
        'page_size' => env('JOBVISION_PAGE_SIZE', 20),
        'base_url' => env('JOBVISION_BASE_URL', 'https://employerapi.jobvision.ir/api/v1.0'),
        'endpoint' => env('JOBVISION_ENDPOINT', 'api/v1.0/JobPost/GetListOfJobPosts'),
        'auth_token' => env('JOBVISION_ACCESS_TOKEN', ''),
        'refresh_token' => env('JOBVISION_REFRESH_TOKEN', ''),
        'token_refresh_threshold' => env('JOBVISION_TOKEN_REFRESH_THRESHOLD', 300),
        'token_url' => env('JOBVISION_TOKEN_URL', 'https://account.jobvision.ir/connect/token'),
        'client_id' => env('JOBVISION_CLIENT_ID', 'EmployerClient'),
        'scope' => env('JOBVISION_SCOPE', 'openid profile JobVisionApi roles offline_access'),
    ],

    'linkedin' => [
        'source_key' => env('LINKEDIN_SOURCE_KEY', 'linkedin'),
        'li_at' => env('LINKEDIN_LI_AT'),
        'csrf_token' => env('LINKEDIN_CSRF_TOKEN'),
        'sdui_endpoint' => env('LINKEDIN_SDUI_ENDPOINT', 'https://www.linkedin.com/flagship-web/rsc-action/actions/server-request'),
        'stream_endpoint' => env('LINKEDIN_STREAM_ENDPOINT', 'https://www.linkedin.com/flagship-web/rsc-action/actions/server-stream-request'),
        'page_size' => env('LINKEDIN_PAGE_SIZE', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Local Ollama fallback provider
    |--------------------------------------------------------------------------
    |
    | Used as the infrastructure-fallback provider when the primary Mimo
    | adapter is unreachable (HTTP 5xx, connection failure, network timeout,
    | transport failure). URLs and credentials are never hardcoded here; they
    | come from environment variables and the services config.
    |
    */

    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),
        'api_key' => env('OLLAMA_API_KEY', ''),
        'model' => env('OLLAMA_MODEL', 'llama3.1:8b'),
    ],
];
