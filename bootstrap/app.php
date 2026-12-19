<?php

use App\Console\Kernel;
use App\Http\Middleware\ApiVersion;
use App\Http\Middleware\ApiVersionMiddleware;
use App\Http\Middleware\EnsureOtpAuthenticated;
use App\Http\Middleware\RBAC\RoleMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/ui/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withKernels()
    ->withCommands([
        // Module-scoped console commands (e.g. chat:index, chat:evaluate) live
        // outside app/Console/Commands so they ship with their module.
        dirname(__DIR__).'/app/Modules/Chat/Console/Commands',
    ])
    ->withSingletons([
        \Illuminate\Contracts\Console\Kernel::class => Kernel::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'rateLimit' => RateLimitMiddleware::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'rbac' => RBACMiddleware::class,
            'apiVersion' => ApiVersionMiddleware::class,
            'api.version' => ApiVersion::class,
            'securityHeaders' => SecurityHeadersMiddleware::class,
            'ensureOtp' => EnsureOtpAuthenticated::class,
            'form.session' => \App\Http\Middleware\FormSessionMiddleware::class,
        ]);

        // Trust reverse proxies so HTTPS behind nginx is detected via X-Forwarded-Proto.
        $middleware->trustProxies(
            at: env('TRUSTED_PROXIES', '127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16'),
        );

        // Force URL generation to use APP_URL / APP_FORCE_SCHEME. Simultaneous
        // mode when APP_FORCE_SCHEME is empty (both http & https work).
        $middleware->append(\App\Http\Middleware\ForceAppUrl::class);

        // The SPA (kanban board, chat) calls /api/v1/* with `credentials:
        // 'same-origin'` and relies on the web session cookie. Laravel's
        // default `api` group only contains `throttle` + `SubstituteBindings`
        // and never starts the session, so `$request->user('web')` inside
        // ApiAuthMiddleware would always be null → 401. Prepend the cookie +
        // session bootstrap so session-authenticated browser calls to the API
        // resolve the web guard. Token (Bearer) callers are unaffected.
        $middleware->api(prepend: [
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'error' => 'Validation failed',
                'messages' => $e->errors(),
            ], 422);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'error' => 'Not found',
                'message' => $e->getMessage() ?: 'The requested resource was not found.',
            ], 404);
        });
    })->create();