<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ApiKeyValidationMiddleware
{
    protected array $exemptRoutes = [
        'health',
        'api/health',
        'api/mobile-auth',
        'api/public',
    ];

    protected int $maxAttemptsPerHour = 100;

    protected int $rateLimitWindow = 3600;

    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $this->extractApiKey($request);

        if ($this->isExemptRoute($request)) {
            return $next($request);
        }

        if ($this->isRateLimited($apiKey, $request)) {
            return response()->json([
                'success' => false,
                'error' => 'rate_limited',
                'message' => 'API rate limit exceeded. Please try again later.',
            ], 429);
        }

        RateLimiter::hit($this->getRateLimitKey($apiKey ?? $request->ip()), $this->rateLimitWindow);

        if (!$this->isValidApiKey($apiKey)) {
            return response()->json([
                'success' => false,
                'error' => 'invalid_api_key',
                'message' => 'Invalid or missing API key.',
            ], 401);
        }

        $request->headers->set('X-API-Key-Validated', 'true');

        return $next($request);
    }

    protected function extractApiKey(Request $request): ?string
    {
        $apiKey = $request->bearerToken();
        
        if ($apiKey) {
            return $apiKey;
        }

        $apiKey = $request->input('api_key');
        
        if ($apiKey) {
            return $apiKey;
        }

        $apiKey = $request->header('X-API-Key');
        
        if ($apiKey) {
            return $apiKey;
        }

        return null;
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

    protected function isValidApiKey(?string $apiKey): bool
    {
        if (! config('auth.api_key_validation.enabled', true)) {
            return true;
        }

        if ($apiKey === null || empty($apiKey)) {
            return false;
        }

        $validKeys = config('auth.api_keys.valid_keys', []);

        if (empty($validKeys)) {
            return \Illuminate\Support\Facades\Hash::check($apiKey, env('API_KEY_HASH', ''));
        }

        return in_array($apiKey, $validKeys, true);
    }

    protected function isRateLimited(?string $apiKey, Request $request): bool
    {
        $key = $this->getRateLimitKey($apiKey ?? $request->ip());
        
        return \Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, $this->maxAttemptsPerHour);
    }

    protected function getRateLimitKey(string $apiKey): string
    {
        if ($apiKey === null) {
            return 'api_key:anon';
        }
        
        return 'api_key:' . md5($apiKey);
    }
}