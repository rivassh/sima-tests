<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiVersionMiddleware
{
    private const DEFAULT_VERSION = 'v1';
    private const SUPPORTED_VERSIONS = ['v1', 'v2'];

    public function handle(Request $request, Closure $next): Response
    {
        $version = $this->resolveVersion($request);
        $request->attributes->set('api_version', $version);

        $response = $next($request);

        $response->headers->set('X-API-Version', $version);
        $response->headers->set('API-Version', $version);
        $response->headers->set('Accept-Version', $version);

        return $response;
    }

    private function resolveVersion(Request $request): string
    {
        // Check URL prefix first (/api/v1/... or /api/v2/...)
        $path = $request->path();
        if (preg_match('#^api/(v[0-9]+)/#', $path, $matches)) {
            $version = $matches[1];
            if (in_array($version, self::SUPPORTED_VERSIONS, true)) {
                return $version;
            }
        }

        // Fallback to Accept-Version header
        $headerVersion = $request->header('Accept-Version');
        if ($headerVersion && in_array($headerVersion, self::SUPPORTED_VERSIONS, true)) {
            return $headerVersion;
        }

        return self::DEFAULT_VERSION;
    }
}