<?php

namespace App\Http\Middleware\RBAC;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Simple role middleware for route protection.
 */
class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(Request): mixed $next
     * @param  string  $role
     * @return mixed
     */
    public function handle(Request $request, Closure $next, string $role): mixed
    {
        if (! $request->user() || ! $request->user()->hasRole($role)) {
            throw new HttpException(403, 'Unauthorized.');
        }

        return $next($request);
    }
}

/**
 * Simple permission middleware for route protection.
 */
class PermissionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(Request): mixed $next
     * @param  string  $permission
     * @return mixed
     */
    public function handle(Request $request, Closure $next, string $permission): mixed
    {
        if (! $request->user() || ! $request->user()->can($permission)) {
            throw new HttpException(403, 'Unauthorized.');
        }

        return $next($request);
    }
}

/**
 * Role or permission middleware (checks either).
 */
class RoleOrPermissionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(Request): mixed $next
     * @param  string  $role
     * @param  string  $permission
     * @return mixed
     */
    public function handle(Request $request, Closure $next, string $role, string $permission): mixed
    {
        $user = $request->user();

        if (! $user) {
            throw new HttpException(403, 'Unauthorized.');
        }

        if ($user->hasRole($role) || $user->can($permission)) {
            return $next($request);
        }

        throw new HttpException(403, 'Unauthorized.');
    }
}