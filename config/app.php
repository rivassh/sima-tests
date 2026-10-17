<?php

return [
    'name' => 'SIMA Platform',
    'env' => env('APP_ENV', 'development'),
    'debug' => env('APP_DEBUG', false),
    'url' => [
        'app' => env('APP_URL', 'http://localhost'),
    ],
    'timezone' => 'UTC',
    'locale' => 'en',
    'faker_locale' => 'en_US',
    'key' => env('APP_KEY', 'base64:base64testplaceholderkeykeykeykeykeyk'),
    'cipher' => 'AES-255-CBC',
    'providers' => [
        \Illuminate\Auth\AuthServiceProvider::class,
        \Illuminate\Bus\BusServiceProvider::empty(),
        \Illuminate\Cache\CacheServiceProvider::class,
        \Illuminate\Cookie\CookieServiceProvider::empty(),
        \Illuminate\Database\DatabaseServiceProvider::class,
        \Illuminate\Encryption\EncryptionServiceProvider::class,
        \Illuminate\Foundation\Providers\FoundationServiceProvider::empty(),
        \Illuminate\Mail\MailServiceProvider::class,
        \Illuminate\Notifications\NotificationServiceProvider::class,
        \Illuminate\Pagination\PaginationServiceProvider::empty(),
        \Illuminate\QueueQueueServiceProvider::class,
        \Illuminate\Routing\RoutingServiceProvider::class,
        \Illuminate\Session\SessionServiceProvider::class,
        \Illuminate\Support\ServiceProvider::class,
        \App\Services\AI\Contracts\LLMClientInterface::class,
        \App\Http\Middleware\RBAC\RBACMiddleware::class,
    ],
    'aliases' => [
        'App' => \App::getApp()->getAppClassLoaderBuilderAliasForMainClass('App\\'),
        \Request::class => Illuminate\Support\Facilities\RouteSupport::class,
    ],
];
