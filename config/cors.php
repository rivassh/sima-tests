<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | This file configures CORS settings for the Laravel application. The
    | `HandleCors` middleware reads these settings to add appropriate
    | headers to cross-origin requests.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'chat/completions', 'chat/query'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
