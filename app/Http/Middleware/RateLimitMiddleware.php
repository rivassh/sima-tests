<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Configurable rate limiter for RBAC/HR endpoints.
 *
 * Enforces both per-minute and per-hour request limits on specific routes.
 * Keyed by user ID (authenticated) or IP (anonymous).
 */
class RateLimitMiddleware
{
    /**
     * Per-minute request limit (blanked => no limit).
     */
    protected int $perMinute = 60;

    /**
     * Per-hour request limit (blank => no limit).
     */
    protected int $perHour = 0;

    /**
     * Limit per minute in seconds (for RateLimiter storage).
     */
    protected int $ttlSeconds = 60;

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = $this->getKey($request);

        // Per-minute limit
        if ($this->perMinute > 0 && RateLimiter::tooManyAttempts($key, $this->perMinute)) {
            return response()->json([
                'success' => false,
                'error' => 'rate_limit_exceeded',
                'message' => 'Too many requests. Please try again later.',
            ], 429);
        }

        if ($this->perMinute > 0) {
            RateLimiter::hit($key, $this->ttlSeconds);
        }

        // Per-hour limit
        if ($this->perHour > 0 && RateLimiter::tooManyAttempts('hour:' . $key, $this->perHour)) {
            return response()->json([
                'success' => false,
                'error' => 'rate_limit_exceeded',
                'message' => 'Hourly request limit exceeded. Please try again later.',
            ], 429);
        }

        if ($this->perHour > 0) {
            RateLimiter::hit('hour:' . $key, 3600);
        }

        return $next($request);
    }

    /**
     * Build the rate limit key based on user identity or anonymous.
     */
    protected function getKey(Request $request): string
    {
        $user = $request->user();
        $key = $user?->id ? ('user:' . $user->id) : 'ip:' . $request->ip();
        return $key;
    }
}