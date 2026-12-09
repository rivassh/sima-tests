<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forces OTP (mobile-only) authentication on all web routes.
 *
 * Blocks any unauthenticated request to protected pages and
 * redirects to the OTP login screen (/chat) for browser
 * requests, or returns 401 for API requests.
 */
class EnsureOtpAuthenticated
{
    /**
     * Pages that bypass OTP authentication (public access only).
     *
     * @var array<string>
     */
    protected array $exemptRoutes = [
        '/chat',
        '/login',
        '/otp',
        '/logout',
        '/health',
        '/api/health',
        '/api/mobile-auth/send-otp',
        '/api/mobile-auth/verify-otp',
        '/api/v1/hr/form-assignments',
        '/api/v1/hr/form-assignments/',
        // Dashboard routes — ordinary users can access the dashboard without OTP.
        // TODO: apply ACL before enabling dashboard access for all users.
        '/hr/dashboard',
        '/api/v1/hr/stats/overview',
        '/v1/hr/stats/overview',
        '/api/v1/hr/users',
        '/v1/hr/users',
        '/api/v1/my-personnel-documents',
        '/v1/my-personnel-documents',
        '/api/v1/my-requests',
        '/v1/my-requests',
        '/api/v1/chat/conversations',
        '/v1/chat/conversations',
        '/api/v1/hr/departments/tree',
        '/v1/hr/departments/tree',
    ];

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->path();

        // Temporary, tightly-scoped dev/debug bypass for HR kanban inspection.
        // Never enable by default; scoped to kanban/candidate HR views and
        // HR APIs required by the kanban board.
        if ($this->isKanbanBypassAllowed($request, $path)) {
            return $next($request);
        }

        // Check if path matches an exempt route
        $isExempt = false;
        foreach ($this->exemptRoutes as $exempt) {
            $exempt = ltrim($exempt, '/');

            if ($path === $exempt || str_starts_with($path, $exempt)) {
                $isExempt = true;
                break;
            }
        }

        // If exempt or already authenticated, allow through
        if ($isExempt || $request->user()) {
            return $next($request);
        }

        // For API routes with no user: return 401 JSON response
        if ($request->is('*api/*') || $request->is('*api/')) {
            return response()->json([
                'success' => false,
                'error' => 'Unauthenticated.',
                'message' => 'OTP authentication required.',
            ], 401);
        }

        // For all other requests: redirect to chat page for OTP login
        return redirect('/chat')->withErrors('ورود از طریق کد تایید الزامی است.');
    }

    private function isKanbanBypassAllowed(Request $request, string $path): bool
    {
        if (! config('hr.kanban_auth_bypass', false)) {
            return false;
        }

        $normalized = '/' . ltrim($path, '/');

        if ($normalized === '/hr/kanban' || str_starts_with($normalized, '/hr/kanban/')) {
            return true;
        }

        if ($normalized === '/hr/candidates' || str_starts_with($normalized, '/hr/candidates/')) {
            return true;
        }

        // HR API endpoints used by the kanban board (jobs + candidates/search).
        if ($request->is('api/v1/hr/jobs') || $request->is('api/v1/hr/jobs/*')) {
            return true;
        }

        if ($request->is('api/v1/hr/candidates') || $request->is('api/v1/hr/candidates/*')) {
            return true;
        }

        return false;
    }
}
