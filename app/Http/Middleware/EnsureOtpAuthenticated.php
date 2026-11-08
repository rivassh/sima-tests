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
}
