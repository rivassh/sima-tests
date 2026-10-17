<?php

use Illuminate\Foundation\Application;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Events\Dispatcher;
use Illuminate\View\ViewServiceProvider;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Cookie\CookieServiceProvider;

$app = new Application(
    $_ENV['APP_ENV'] ?? 'production',
    __DIR__ . '/..'
);

$app->singleton('config', function ($app) {
    return new Repository([]);
});

$app->singleton('files', function () {
    return new Filesystem();
});

$app->singleton('events', function ($app) {
    return new Dispatcher($app);
});

$app->register(Illuminate\Foundation\Providers\FoundationServiceProvider::class);
$app->register(ViewServiceProvider::class);
$app->register(RoutingServiceProvider::class);
$app->register(SessionServiceProvider::class);
$app->register(CookieServiceProvider::class);

$app->singleton(Illuminate\Contracts\Http\Kernel::class, App\Http\Kernel::class);
$app->singleton(Illuminate\Contracts\Debug\ExceptionHandler::class, App\Exceptions\Handler::class);
$app->singleton(Illuminate\Contracts\Console\Kernel::class, App\Console\Kernel::class);

$app->register(App\Providers\AuthServiceProvider::class);
$app->register(App\Providers\SearchServiceProvider::class);
$app->register(App\Providers\AIServiceProvider::class);
$app->register(App\Modules\HR\Providers\HRServiceProvider::class);

return $app;
