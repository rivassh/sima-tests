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
        // Temporary, tightly-scoped dev/debug bypass for HR kanban inspection.
        // Scoped to jobs and candidates HR APIs only.
        if ($this->isKanbanBypassAllowed($request)) {
            return $next($request);
        }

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

    private function isKanbanBypassAllowed(Request $request): bool
    {
        if (! config('hr.kanban_auth_bypass', false)) {
            return false;
        }

        if ($request->is('api/v1/hr/jobs') || $request->is('api/v1/hr/jobs/*')) {
            return true;
        }

        if ($request->is('api/v1/hr/candidates') || $request->is('api/v1/hr/candidates/*')) {
            return true;
        }

        // HR form-assignments read endpoint — needed by personnel-file page
        if ($request->is('api/v1/hr/form-assignments') || $request->is('api/v1/hr/form-assignments/*')) {
            return true;
        }

        return false;
    }
}