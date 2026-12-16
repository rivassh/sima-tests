<?php

use App\Models\User;

return [

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    'mobile_otp' => [
        'dev_mode' => env('MOBILE_OTP_DEV_MODE', in_array(env('APP_ENV', 'production'), ['local', 'development'], true)),
        'dev_code' => '123456',
    ],

    'admin_login' => [
        'enabled' => env('ADMIN_SEPARATE_LOGIN_ENABLED', true),
        'path' => env('ADMIN_LOGIN_PATH', '/admin/login'),
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
        'sanctum' => [
            'driver' => 'sanctum',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
            'login' => 'admin.login',
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),
];
