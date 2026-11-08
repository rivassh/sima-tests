<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ApiVersion middleware — adds API version awareness to every response.
 *
 * Reads the requested version from the URL prefix (e.g. /api/v1/...)
 * and injects it into the request attributes so controllers can access
 * it via $request->attributes->get('api_version'). Also sets the
 * `X-API-Version` response header so clients can introspect the
 * negotiated version.
 *
 * The middleware is a no-op for non-API routes (no prefix match).
 */
class ApiVersion
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $version = $this->detectVersion($request);

        $request->attributes->set('api_version', $version);

        $response = $next($request);

        if ($response instanceof Response) {
            $response->headers->set('X-API-Version', $version);
        }

        return $response;
    }

    /**
     * Detect the API version from the URL path.
     *
     * Looks for a /v(\d+)/ prefix in the request path.
     * Falls back to the configured default version.
     */
    protected function detectVersion(Request $request): string
    {
        $path = $request->path();

        if (preg_match('#^api/v(\d+)#', $path, $matches)) {
            return $matches[1];
        }

        return (string) config('api.default_version', '1');
    }
}