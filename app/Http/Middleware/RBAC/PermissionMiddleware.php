<?php

namespace App\Http\Middleware\RBAC;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Check permission before allowing a request.
 */
class PermissionMiddleware
{
    public function handle(Request $request, Closure $next, string $permission): mixed
    {
        if (! $request->user() || ! $request->user()->can($permission)) {
            throw new HttpException(403, 'Unauthorized.');
        }

        return $next($request);
    }
}
