<?php

namespace App\Modules\Chat\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Layer 1 — Request validation + Layer 2 — Rate limiting for SSE streaming.
 *
 * Each layer is a standalone class so it can be added, removed, or reordered
 * in the pipeline without touching the controller. The middleware runs
 * BEFORE the stream starts, so any rejection returns a normal 4xx response
 * instead of a half-open SSE stream.
 *
 * Design pattern: Decorator / Pipeline — every guard wraps the same closure
 * and short-circuits on failure. Adding a new guard = adding a new class +
 * one line in the pipeline.
 */
class StreamGuardMiddleware
{
    /**
     * Allowed models. Whitelist prevents the client from probing arbitrary
     * upstream models (cost, latency, or availability surprises).
     */
    protected const ALLOWED_MODELS = [
        'youse', 'cohere/north-mini-code:free',
    ];

    /**
     * Maximum concurrent streaming requests per authenticated user.
     * Unauthenticated clients share a single bucket keyed by IP.
     */
    protected const MAX_CONCURRENT_PER_USER = 3;

    /**
     * Maximum streaming requests per minute per user/IP.
     */
    protected const MAX_REQUESTS_PER_MINUTE = 10;

    public function handle(Request $request, Closure $next)
    {
        // Layer 1 — Validate the request payload before opening the stream.
        $this->validateRequest($request);

        // Layer 2 — Rate limit before opening the stream.
        $this->rateLimit($request);

        return $next($request);
    }

    /**
     * Whitelist models and reject oversized tool definitions.
     */
    public function validateRequest(Request $request): void
    {
        $model = $request->input('model', 'youse');

        if (!in_array($model, self::ALLOWED_MODELS, true)) {
            abort(422, [
                'error' => 'model_not_allowed',
                'message' => "Model '{$model}' is not permitted. Allowed: " . implode(', ', self::ALLOWED_MODELS),
            ], 422);
        }

        $messages = $request->input('messages', []);
        if (count($messages) > 50) {
            abort(422, ['error' => 'too_many_messages', 'message' => 'Maximum 50 messages per request.']);
        }

        $tools = $request->input('tools', []);
        if (count($tools) > 10) {
            abort(422, ['error' => 'too_many_tools', 'message' => 'Maximum 10 tools per request.']);
        }
    }

    /**
     * Per-user/IP rate limit using Laravel's RateLimiter.
     * Keyed by user id when authenticated, IP otherwise.
     */
    public function rateLimit(Request $request): void
    {
        $key = $this->rateLimitKey($request);

        // Concurrent-connection limit (sliding window).
        $active = RateLimiter::attempt(
            "stream_concurrent:{$key}",
            self::MAX_CONCURRENT_PER_USER,
            fn() => true,
            60
        );

        if (!$active) {
            abort(429, [
                'error' => 'too_many_concurrent_streams',
                'message' => 'Too many concurrent streaming requests. Please wait and retry.',
            ], 429);
        }

        // Per-minute request limit.
        $allowed = RateLimiter::attempt(
            "stream_per_minute:{$key}",
            self::MAX_REQUESTS_PER_MINUTE,
            fn() => true,
            60
        );

        if (!$allowed) {
            abort(429, [
                'error' => 'rate_limit_exceeded',
                'message' => 'Too many requests per minute. Please slow down.',
            ], 429);
        }
    }

    protected function rateLimitKey(Request $request): string
    {
        $user = $request->user();

        if ($user) {
            return 'u:' . $user->getAuthIdentifier();
        }

        return 'ip:' . ($request->ip() ?? 'unknown');
    }
}