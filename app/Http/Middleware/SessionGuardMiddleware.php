<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

class SessionGuardMiddleware
{
    protected array $exemptRoutes = [
        'login',
        'otp',
        'logout',
        'health',
        'api/health',
        'api/mobile-auth',
        'api/public',
    ];

    protected int $maxConcurrentSessions = 5;

    protected int $sessionTimeoutMinutes = 120;

    public function __construct()
    {
        $this->maxConcurrentSessions = config('auth.session.max_concurrent_sessions', 5);
        $this->sessionTimeoutMinutes = config('auth.session.session_timeout_minutes', 120);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isExemptRoute($request)) {
            return $next($request);
        }

        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => 'unauthenticated',
                'message' => 'Authentication required.',
            ], 401);
        }

        if (!$this->validateSession($user, $request)) {
            Auth::logout();
            Session::invalidate();
            Session::regenerateToken();

            return response()->json([
                'success' => false,
                'error' => 'session_invalid',
                'message' => 'Session has expired or been invalidated. Please log in again.',
            ], 401);
        }

        if ($this->exceedsMaxSessions($user)) {
            return response()->json([
                'success' => false,
                'error' => 'max_sessions_exceeded',
                'message' => 'Maximum concurrent sessions exceeded. Please log out from other devices.',
            ], 401);
        }

        $this->updateSessionActivity($user, $request);

        return $next($request);
    }

    protected function isExemptRoute(Request $request): bool
    {
        $path = $request->path();

        foreach ($this->exemptRoutes as $exempt) {
            if (str_contains($path, $exempt)) {
                return true;
            }
        }

        return false;
    }

    protected function validateSession($user, Request $request): bool
    {
        $lastActivity = Session::get('last_activity');

        if ($lastActivity) {
            $elapsed = abs(now()->diffInMinutes($lastActivity));
            if ($elapsed > $this->sessionTimeoutMinutes) {
                return false;
            }
        }

        $storedIp = Session::get('ip_address');
        $currentIp = $request->ip();

        if ($storedIp && $storedIp !== $currentIp && config('auth.session.ip_binding', true)) {
            return false;
        }

        $storedUa = Session::get('user_agent');
        $currentUa = $request->userAgent();

        if ($storedUa && $storedUa !== $currentUa && config('auth.session.ua_binding', true)) {
            return false;
        }

        return true;
    }

    protected function exceedsMaxSessions($user): bool
    {
        $cacheKey = "user_sessions:{$user->id}";

        return (int) Cache::get($cacheKey, 0) >= $this->maxConcurrentSessions;
    }

    protected function revokeOldestSession($user): void
    {
        Cache::forget("user_sessions:{$user->id}");

        Session::invalidate();
        Session::regenerateToken();
    }

    protected function updateSessionActivity($user, Request $request): void
    {
        Session::put('last_activity', now());
        Session::put('ip_address', $request->ip());
        Session::put('user_agent', $request->userAgent());

        $cacheKey = "user_sessions:{$user->id}";
        $ttl = now()->addMinutes($this->sessionTimeoutMinutes);

        Cache::put($cacheKey, (int) Cache::get($cacheKey, 0) + 1, $ttl);
    }
}