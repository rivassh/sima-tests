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
        if (!$request->user()) {
            return response()->json([
                'success' => false,
                'error' => 'Unauthenticated.',
                'message' => 'Authentication required.',
            ], 401);
        }

        return $next($request);
    }
}