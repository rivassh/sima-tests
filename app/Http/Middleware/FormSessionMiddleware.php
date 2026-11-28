<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class FormSessionMiddleware
{
    protected const CACHE_PREFIX = 'form_session:';

    protected const TTL_MINUTES = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $sanctumUser = $request->user('sanctum');

        if ($sanctumUser) {
            return $next($request);
        }

        // Browser-logged-in users (web session) are allowed through as well,
        // so Sanctum/authenticated users are unaffected by this middleware.
        if ($request->user()) {
            return $next($request);
        }

        $token = $request->header('X-Form-Session');

        if (! $token) {
            return response()->json([
                'success' => false,
                'error' => 'unauthenticated',
                'message' => 'Form session required. Verify your phone number first.',
            ], 401);
        }

        $cacheKey = self::CACHE_PREFIX . $token;
        $data = Cache::get($cacheKey);

        if (! $data || ! isset($data['user_id'])) {
            return response()->json([
                'success' => false,
                'error' => 'session_expired',
                'message' => 'Form session has expired or is invalid. Please verify your phone number again.',
            ], 401);
        }

        $user = User::find($data['user_id']);

        if (! $user) {
            Cache::forget($cacheKey);

            return response()->json([
                'success' => false,
                'error' => 'user_not_found',
                'message' => 'The user associated with this form session no longer exists.',
            ], 401);
        }

        Auth::guard('sanctum')->setUser($user);

        return $next($request);
    }
}
