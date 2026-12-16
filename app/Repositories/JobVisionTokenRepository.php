<?php

namespace App\Repositories;

interface JobVisionTokenRepository
{
    public function getCurrentToken(): ?string;

    public function setToken(string $token): void;

    public function invalidateToken(string $token): void;

    public function getTokenWithExpiry(): array;

    public function isTokenExpired(): bool;

    public function getTokenRemainingTime(): int;

    public function getRefreshToken(): ?string;

    public function setRefreshToken(string $token): void;

    public function invalidateRefreshToken(): void;
}
