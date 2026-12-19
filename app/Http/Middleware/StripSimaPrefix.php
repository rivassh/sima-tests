<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Strip the `/sima/` URL prefix when the application is served under a
 * subdirectory (e.g. http://10.1.14.95/sima). Ensures Laravel's router
 * sees paths without the prefix regardless of whether traffic goes through
 * nginx or hits php artisan serve directly.
 */
class StripSimaPrefix
{
    public function handle(Request $request, Closure $next)
    {
        if (str_starts_with($request->path(), 'sima/')) {
            $request->setPathInfo(substr($request->pathInfo(), strlen('sima/')));
        }

        return $next($request);
    }
}
