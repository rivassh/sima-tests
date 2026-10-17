<?php

use Illuminate\Foundation\Application;

$app = new Application(
    $_ENV['APP_ENV'] ?? 'production',
    __DIR__ . '/..'
);

$app->register(App\Providers\AuthServiceProvider::class);
$app->register(App\Providers\SearchServiceProvider::class);
$app->register(App\Providers\AIServiceProvider::class);
$app->register(App\Modules\HR\Providers\HRServiceProvider::class);

return $app;