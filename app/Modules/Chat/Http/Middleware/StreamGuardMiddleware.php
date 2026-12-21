<?php

namespace App\Modules\Chat\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Layer 1 — Request validation + Layer 2 — Rate limiting for SSE streaming.
 *
 * The middleware is registered in the route pipeline so Laravel releases the
 * concurrency slot in terminate() after the response (including a streamed
 * SSE response) has been fully sent. Rejections return a JSON 429 with a
 * Retry-After header instead of aborting with an unhangable error.
 */
class StreamGuardMiddleware
{
    /**
     * Allowed models. Whitelist prevents the client from probing arbitrary
     * upstream models (cost, latency, or availability surprises).
     */
    protected const ALLOWED_MODELS = [
        'youse', 'cohere/north-mini-code:free', 'mimo',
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

    /**
     * Lifetime of the concurrency counter bucket.
     */
    protected const CONCURRENCY_WINDOW_SECONDS = 60;

    public function handle(Request $request, Closure $next)
    {
        // Layer 1 — Validate the request payload before opening the stream.
        $this->validateRequest($request);

        $key = $this->rateLimitKey($request);

        // Layer 2 — Per-minute request limit.
        if (!$this->allowPerMinute($key)) {
            Log::warning('chat.rate_limited', [
                'key' => $key,
                'limit' => self::MAX_REQUESTS_PER_MINUTE,
            ]);

            return $this->tooManyRequests(
                'Too many requests per minute. Please slow down.',
                self::CONCURRENCY_WINDOW_SECONDS
            );
        }

        // Layer 3 — Concurrent request limit. The slot is released in
        // terminate() once the response has finished streaming.
        if (!$this->acquireConcurrency($key)) {
            Log::warning('chat.stream_concurrency_rejected', [
                'key' => $key,
                'limit' => self::MAX_CONCURRENT_PER_USER,
            ]);

            return $this->tooManyRequests(
                'Too many concurrent streaming requests. Please wait and retry.',
                self::CONCURRENCY_WINDOW_SECONDS
            );
        }

        $request->attributes->set('_chat_concurrency_acquired', true);

        return $next($request);
    }

    public function terminate(Request $request, $response): void
    {
        if ($request->attributes->get('_chat_concurrency_acquired') === true) {
            $this->releaseConcurrency($this->rateLimitKey($request));
            $request->attributes->set('_chat_concurrency_acquired', false);
        }
    }

    /**
     * Whitelist models and reject oversized tool definitions.
     */
    public function validateRequest(Request $request): void
    {
        $model = $request->input('model', 'youse');

        if (!in_array($model, self::ALLOWED_MODELS, true)) {
            abort(422, "Model '{$model}' is not permitted. Allowed: " . implode(', ', self::ALLOWED_MODELS));
        }

        $messages = $request->input('messages', []);
        if (count($messages) > 50) {
            abort(422, 'Maximum 50 messages per request.');
        }

        $tools = $request->input('tools', []);
        if (count($tools) > 10) {
            abort(422, 'Maximum 10 tools per request.');
        }
    }

    private function allowPerMinute(string $key): bool
    {
        return RateLimiter::attempt(
            "stream_per_minute:{$key}",
            self::MAX_REQUESTS_PER_MINUTE,
            fn() => true,
            self::CONCURRENCY_WINDOW_SECONDS
        );
    }

    private function acquireConcurrency(string $key): bool
    {
        $bucket = "stream_concurrent:{$key}";

        if (!Cache::has($bucket)) {
            Cache::put($bucket, 1, self::CONCURRENCY_WINDOW_SECONDS);

            return true;
        }

        $current = (int) Cache::get($bucket, 0);

        if ($current >= self::MAX_CONCURRENT_PER_USER) {
            return false;
        }

        Cache::increment($bucket);

        return true;
    }

    private function releaseConcurrency(string $key): void
    {
        $bucket = "stream_concurrent:{$key}";
        $remaining = Cache::decrement($bucket);

        if ($remaining <= 0) {
            Cache::forget($bucket);
        }
    }

    private function tooManyRequests(string $message, int $retryAfter): JsonResponse
    {
        return response()->json([
            'error' => 'too_many_requests',
            'message' => $message,
        ], 429)->header('Retry-After', (string) $retryAfter);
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