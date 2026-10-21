<?php

namespace App\Repositories;

use Illuminate\Support\Facades\Cache;

/**
 * CacheJobVisionTokenRepository
 *
 * Ported from cchat. Stores the JobVision employer API bearer token in the
 * cache (survives restarts) and falls back to the config/env token.
 *
 * Note: the JobVision API validates the token itself, so `isTokenExpired()`
 * only reports "no token at all" — a 401 from the API is the real expiry signal.
 */
class CacheJobVisionTokenRepository implements JobVisionTokenRepository
{
    private const string CACHE_KEY = 'jobvision.auth_token';

    private const string CACHE_EXPIRY_KEY = 'jobvision.auth_token_expiry';

    public function getCurrentToken(): ?string
    {
        $token = Cache::get(self::CACHE_KEY);

        if ($token && ! $this->isTokenExpired()) {
            return $token;
        }

        if ($token) {
            Cache::forget(self::CACHE_KEY);
            Cache::forget(self::CACHE_EXPIRY_KEY);
        }

        return config('services.jobvision.auth_token');
    }

    public function setToken(string $token): void
    {
        $expiry = $this->decodeExpiry($token);
        Cache::forever(self::CACHE_KEY, $token);
        Cache::forever(self::CACHE_EXPIRY_KEY, $expiry);
    }

    public function getTokenWithExpiry(): array
    {
        return [
            'token' => Cache::get(self::CACHE_KEY),
            'expiry' => Cache::get(self::CACHE_EXPIRY_KEY),
        ];
    }

    public function isTokenExpired(): bool
    {
        $token = Cache::get(self::CACHE_KEY);

        if (! $token) {
            $configToken = config('services.jobvision.auth_token');

            return ! $configToken;
        }

        return false;
    }

    public function getTokenRemainingTime(): int
    {
        $token = Cache::get(self::CACHE_KEY);

        if (! $token) {
            return 0;
        }

        $expiry = $this->decodeExpiry($token);

        if ($expiry === null) {
            return 0;
        }

        return max(0, $expiry - time());
    }

    private function decodeExpiry(string $token): ?int
    {
        $parts = explode('.', $token);

        if (count($parts) < 2) {
            return null;
        }

        $payload = base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[1]));

        if ($payload === false) {
            return null;
        }

        if (preg_match('/"exp"\s*:\s*(\d+)/', $payload, $matches)) {
            return (int) $matches[1];
        }

        $data = json_decode($payload, true);

        if (! is_array($data) || ! isset($data['exp'])) {
            return null;
        }

        return (int) $data['exp'];
    }
}
