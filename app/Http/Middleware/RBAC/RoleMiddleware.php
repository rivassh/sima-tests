<?php

namespace App\Http\Middleware\RBAC;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Check role(s) before allowing a request.
 *
 * @param  string  $role  Required role (single or pipe-separated)
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string $role): mixed
    {
        if (! $request->user() || ! $request->user()->hasRole($role)) {
            throw new HttpException(403, 'Unauthorized.');
        }

        return $next($request);
    }
}
