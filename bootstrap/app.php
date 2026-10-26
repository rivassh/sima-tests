<?php

use App\Http\Middleware\RateLimitMiddleware;
use App\Http\Middleware\RBAC\PermissionMiddleware;
use App\Http\Middleware\RBAC\RBACMiddleware;
use App\Http\Middleware\RBAC\RoleMiddleware;
use App\Http\Middleware\RBAC\RoleOrPermissionMiddleware;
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
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'rateLimit' => RateLimitMiddleware::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'rbac' => RBACMiddleware::class,
            'apiVersion' => \App\Http\Middleware\ApiVersionMiddleware::class,
            'securityHeaders' => \App\Http\Middleware\SecurityHeadersMiddleware::class,
        ]);

        // API version middleware alias
        $middleware->alias([
            'api.version' => \App\Http\Middleware\ApiVersion::class,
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
