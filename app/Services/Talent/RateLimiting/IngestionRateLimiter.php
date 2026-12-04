<?php

declare(strict_types=1);

namespace App\Services\Talent\RateLimiting;

use Closure;
use Illuminate\Cache\RateLimiter;

/**
 * Per-source rate limiter for talent profile ingestion.
 *
 * Enforces a fixed-window attempt budget per source so external providers
 * are not hammered during backfills or scheduled retries. Backed by Laravel's
 * RateLimiter (cache store), so it honours the configured cache driver
 * (array in tests, redis in production).
 */
class IngestionRateLimiter
{
    /** Exit code used by the ingest command when throttled. */
    public const THROTTLED_EXIT_CODE = 2;

    private const KEY_PREFIX = 'talent:ingest';

    public function __construct(
        private readonly RateLimiter $limiter,
        private readonly int $maxAttempts = 60,
        private readonly int $decaySeconds = 60,
    ) {
    }

    public function key(string $source): string
    {
        return self::KEY_PREFIX . ':' . strtolower(trim($source));
    }

    public function maxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public function decaySeconds(): int
    {
        return $this->decaySeconds;
    }

    public function attempts(string $source): int
    {
        return $this->limiter->attempts($this->key($source));
    }

    public function tooManyAttempts(string $source): bool
    {
        return $this->limiter->tooManyAttempts($this->key($source), $this->maxAttempts);
    }

    public function availableIn(string $source): int
    {
        return $this->limiter->availableIn($this->key($source));
    }

    /**
     * Execute $callback only if the source is within its attempt budget.
     *
     * @param callable():mixed $callback
     *
     * @return array{status:string, result?:mixed, retry_after?:int}
     */
    public function attempt(string $source, Closure $callback): array
    {
        if ($this->tooManyAttempts($source)) {
            return [
                'status' => 'throttled',
                'retry_after' => $this->availableIn($source),
            ];
        }

        $this->limiter->hit($this->key($source), $this->decaySeconds);

        return [
            'status' => 'executed',
            'result' => $callback(),
        ];
    }

    public function clear(string $source): void
    {
        $this->limiter->clear($this->key($source));
    }
}