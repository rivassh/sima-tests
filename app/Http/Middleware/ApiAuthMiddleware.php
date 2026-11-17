<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API Authentication middleware.
 *
 * Returns 401 for unauthenticated requests to API routes
 * instead of redirecting to a login page.
 */
class ApiAuthMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Accept either a session-authenticated user (web guard, e.g. browser
        // login) or a Sanctum Bearer-token user (sanctum guard, e.g. API /
        // SPA clients). The hr API is consumed by both the server-rendered
        // UI and token-based callers, so both guards must be honoured.
        // Checking the sanctum guard avoids a 401 for callers that send
        // `Authorization: Bearer <sanctum-token>` but no web session.
        foreach (['web', 'sanctum'] as $guard) {
            if ($request->user($guard)) {
                return $next($request);
            }
        }

        return response()->json([
            'success' => false,
            'error' => 'Unauthenticated.',
            'message' => 'Authentication required.',
        ], 401);
    }
}