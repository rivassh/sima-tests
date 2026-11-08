<?php

return [
    'ai' => [
        'modular_mimo_adapter' => [
            'base_url' => env('MODULAR_MIMO_ADAPTER_BASE_URL', 'http://modular-mimo-adapter:8000'),
        ],

        'retry' => [
            'max_retries' => env('AI_RETRY_MAX_RETRIES', 3),
            'base_delay_ms' => env('AI_RETRY_BASE_DELAY_MS', 1000),
            'backoff_multiplier' => env('AI_RETRY_BACKOFF_MULTIPLIER', 2.0),
        ],

        'request_timeout' => env('AI_REQUEST_TIMEOUT', 120),

        'normalizer' => 'app.services.ai.helpers.persian.normalizer.PersianNormalizer',
        'rtl_helper' => 'app.services.ai.helpers.rtl.RTLHelper',
    ],
];