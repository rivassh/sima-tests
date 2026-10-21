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
        'base_url' => env('JOBVISION_BASE_URL', 'https://employerapi.jobvision.ir'),
        'endpoint' => env('JOBVISION_ENDPOINT', 'api/v1.0/JobPost/GetListOfJobPosts'),
        'auth_token' => env('JOBVISION_AUTH_TOKEN', ''),
    ],
];
