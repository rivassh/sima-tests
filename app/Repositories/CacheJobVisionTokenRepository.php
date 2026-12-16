<?php

namespace App\Repositories;

use Illuminate\Support\Facades\Cache;

/**
 * CacheJobVisionTokenRepository
 *
 * Ported from cchat. Stores the JobVision employer API bearer token in the
 * cache (survives restarts) and falls back to the config/env token.
 */
class CacheJobVisionTokenRepository implements JobVisionTokenRepository
{
    private const string CACHE_KEY = 'jobvision.auth_token';

    private const string CACHE_EXPIRY_KEY = 'jobvision.auth_token_expiry';

    private const string CACHE_REFRESH_KEY = 'jobvision.refresh_token';

    private const int EXPIRY_SKEW_SECONDS = 30;

    public function getCurrentToken(): ?string
    {
        $token = Cache::get(self::CACHE_KEY);

        if ($token && ! $this->tokenIsExpired($token)) {
            return $token;
        }

        if ($token) {
            Cache::forget(self::CACHE_KEY);
            Cache::forget(self::CACHE_EXPIRY_KEY);
        }

        $token = config('services.jobvision.auth_token');

        return is_string($token) && $token !== '' && ! $this->tokenIsExpired($token)
            ? $token
            : null;
    }

    public function setToken(string $token): void
    {
        $expiry = $this->decodeExpiry($token);

        if ($this->tokenIsExpired($token)) {
            throw new \InvalidArgumentException('The JobVision token is already expired or too close to expiry.');
        }

        Cache::forever(self::CACHE_KEY, $token);
        Cache::forever(self::CACHE_EXPIRY_KEY, $expiry);
    }

    public function invalidateToken(string $token): void
    {
        $cachedToken = Cache::get(self::CACHE_KEY);

        if (is_string($cachedToken) && hash_equals($cachedToken, $token)) {
            Cache::forget(self::CACHE_KEY);
            Cache::forget(self::CACHE_EXPIRY_KEY);
        }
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
        return $this->getCurrentToken() === null;
    }

    public function getTokenRemainingTime(): int
    {
        $token = $this->getCurrentToken();

        if (! $token) {
            return 0;
        }

        $expiry = $this->decodeExpiry($token);

        if ($expiry === null) {
            return 0;
        }

        return max(0, $expiry - time());
    }

    public function getRefreshToken(): ?string
    {
        return Cache::get(self::CACHE_REFRESH_KEY);
    }

    public function setRefreshToken(string $token): void
    {
        Cache::forever(self::CACHE_REFRESH_KEY, $token);
    }

    public function invalidateRefreshToken(): void
    {
        Cache::forget(self::CACHE_REFRESH_KEY);
    }

    private function decodeExpiry(string $token): ?int
    {
        $parts = explode('.', $token);

        if (count($parts) < 2) {
            return null;
        }

        $encodedPayload = strtr($parts[1], '-_', '+/');
        $encodedPayload .= str_repeat('=', (4 - strlen($encodedPayload) % 4) % 4);
        $payload = base64_decode($encodedPayload, true);

        if ($payload === false) {
            return null;
        }

        $data = json_decode($payload, true);

        if (! is_array($data) || ! isset($data['exp']) || ! is_numeric($data['exp'])) {
            return null;
        }

        return (int) $data['exp'];
    }

    private function tokenIsExpired(string $token): bool
    {
        $expiry = $this->decodeExpiry($token);

        return $expiry !== null && $expiry <= time() + self::EXPIRY_SKEW_SECONDS;
    }
}
