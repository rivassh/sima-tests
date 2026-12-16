<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class EnhancedAuthMiddleware
{
    protected int $maxLoginAttempts = 5;

    protected int $lockoutMinutes = 15;

    protected int $decaySeconds = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'error' => 'unauthenticated',
                'message' => 'Authentication required.',
            ], 401);
        }

        if (!$this->isAccountActive($user)) {
            return response()->json([
                'success' => false,
                'error' => 'account_inactive',
                'message' => 'Account is inactive. Please contact an administrator.',
            ], 403);
        }

        if ($this->isAccountLocked($user, $request)) {
            return response()->json([
                'success' => false,
                'error' => 'account_locked',
                'message' => 'Account is temporarily locked due to multiple failed login attempts. Please try again later.',
            ], 429);
        }

        $this->recordActivity($user, $request);

        return $next($request);
    }

    protected function isAccountActive($user): bool
    {
        $status = $user->status ?? 'active';
        return $status === 'active';
    }

    protected function isAccountLocked($user, Request $request): bool
    {
        $key = "login_attempts:{$user->id}";
        
        if (RateLimiter::tooManyAttempts($key, $this->maxLoginAttempts)) {
            return true;
        }

        return false;
    }

    protected function recordActivity($user, Request $request): void
    {
        $user->last_login_at = now();
        $user->last_login_ip = $request->ip();
        $user->save();
    }
}