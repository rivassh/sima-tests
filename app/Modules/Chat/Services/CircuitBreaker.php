<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Layer 4 — Circuit breaker for the upstream LLM gateway.
 *
 * Monitors consecutive failures per model/endpoint. Once failures reach
 * the threshold the breaker "opens" and short-circuits subsequent requests
 * with an SSE `error` event for the cool-down window.
 *
 * State is persisted in the Laravel cache so it survives across PHP
 * processes (important when Laravel Octane or multiple workers are used).
 *
 * Usage:
 *   $breaker = app(CircuitBreaker::class);
 *   if ($breaker->isOpen('youse')) { yield error event; }
 *   try { $result = $client->chat($payload); $breaker->recordSuccess('youse'); }
 *   catch (\Throwable $e) { $breaker->recordFailure('youse', $e); }
 */
class CircuitBreaker
{
    public const DEFAULT_THRESHOLD = 5;
    public const DEFAULT_COOLDOWN = 30;          // seconds
    public const STATE_KEY = 'circuit_breaker:%s'; // model-key → state

    public function __construct(
        protected int $failureThreshold = self::DEFAULT_THRESHOLD,
        protected int $cooldownSeconds = self::DEFAULT_COOLDOWN,
    ) {}

    /**
     * Check whether the breaker is open for the given model.
     */
    public function isOpen(string $model): bool
    {
        $state = $this->getState($model);

        if ($state['status'] !== 'open') {
            return false;
        }

        // Auto-retry after cooldown (→ "half-open" probe).
        if (time() - $state['opened_at'] >= $this->cooldownSeconds) {
            $this->setState($model, ['status' => 'half_open', 'opened_at' => null, 'failures' => $state['failures']]);
            return false;
        }

        return true;
    }

    /**
     * Record a successful request — resets the failure counter.
     */
    public function recordSuccess(string $model): void
    {
        $this->setState($model, ['status' => 'closed', 'opened_at' => null, 'failures' => 0]);
    }

    /**
     * Record a failed request. Increments failure counter and opens
     * the breaker if threshold is reached.
     */
    public function recordFailure(string $model, ?\Throwable $e = null): void
    {
        $state = $this->getState($model);
        $state['failures']++;

        if ($state['failures'] >= $this->failureThreshold) {
            $state['status'] = 'open';
            $state['opened_at'] = time();
        }

        $this->setState($model, $state);
    }

    /**
     * Wrap an HTTP call with circuit-breaker protection.
     *
     * @param string $model
     * @param callable $httpCall  Returns the response array.
     * @param \Closure $onError   Yield an SSE error event on failure.
     * @return mixed
     */
    public function call(string $model, callable $httpCall, ?\Closure $onError = null)
    {
        if ($this->isOpen($model)) {
            $error = new RuntimeException(
                "Circuit breaker open for model '{$model}'. Retrying in {$this->cooldownSeconds}s."
            );
            if ($onError) {
                $onError($error);
            }
            throw $error;
        }

        try {
            $result = $httpCall();
            $this->recordSuccess($model);
            return $result;
        } catch (\Throwable $e) {
            $this->recordFailure($model, $e);
            if ($onError) {
                $onError($e);
            }
            throw $e;
        }
    }

    protected function getState(string $model): array
    {
        return Cache::get(
            sprintf(self::STATE_KEY, $model),
            ['status' => 'closed', 'opened_at' => null, 'failures' => 0]
        );
    }

    protected function setState(string $model, array $state): void
    {
        Cache::put(sprintf(self::STATE_KEY, $model), $state, now()->addHour());
    }
}
