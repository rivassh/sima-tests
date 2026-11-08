<?php

namespace App\Http\Middleware\RBAC;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Grant access when the user holds (any) required role OR permission.
 */
class RoleOrPermissionMiddleware
{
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
