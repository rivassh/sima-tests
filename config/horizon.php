<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Horizon Configuration
    |--------------------------------------------------------------------------
    |
    | This configuration file allows you to configure the Horizon dashboard
    | and its queue worker processes. Horizon provides a beautiful dashboard
    | and code-driven configuration for your Laravel queue.
    |
    */

    'use' => 'default',

    'environments' => [
        'production' => [
            'supervisor-1' => [
                'maxProcesses' => 10,
                'balanceMaxShift' => 1,
                'balanceCooldown' => 3,
            ],
        ],
        'local' => [
            'supervisor-1' => [
                'maxProcesses' => 3,
                'balanceMaxShift' => 1,
                'balanceCooldown' => 3,
            ],
        ],
    ],

    'domain' => env('HORIZON_DOMAIN', 'localhost'),

    'path' => env('HORIZON_PATH', 'horizon'),

    'queue' => [
        'default',
        'redis',
    ],

    'shortcuts' => [
        \Laravel\Horizon\Watchers\TaskWatcher::class,
        \Laravel\Horizon\Watchers\MemoryWatcher::class,
    ],

    'trim' => [
        'recent' => 100,
        'pending' => 100,
        'completed' => 100,
        'failures' => 100,
    ],

    'metrics' => [
        'read_timeout' => 60,
        'key' => 'horizon:metrics',
    ],

    'notifications' => [
        'slack' => env('HORIZON_SLACK_WEBHOOK'),
    ],
];