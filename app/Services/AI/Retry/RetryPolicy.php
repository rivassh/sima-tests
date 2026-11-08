<?php

namespace App\Services\AI\Retry;

class RetryPolicy
{
    public function __construct(
        public int $maxRetries = 3,
        public int $baseDelayMs = 1000,
        public float $backoffMultiplier = 2.0,
        public array $retryableStatusCodes = [429, 500, 502, 503, 504],
        public array $blacklistableStatusCodes = [401, 403, 429]
    ) {}
}