<?php

namespace App\Services\Talent\Crawlers;

use Illuminate\Support\Facades\Cache;

/**
 * Translates JobVision collection progress into a cache-backed snapshot
 * the chat UI polls via GET /api/v1/chat/collect/status.
 *
 * Stored under the `jobvision.progress` cache key. The per-request Lock over
 * `jobvision.chat_collection` serializes execution; this snapshot also carries
 * the final result/error so observers (409 attach or after an initiating 504)
 * can poll progress and see the outcome.
 */
class JobVisionProgressTracker
{
    private const KEY = 'jobvision.progress';
    private const TTL = 3600;

    public function start(): void
    {
        Cache::put(self::KEY, [
            'running' => true,
            'current' => 0,
            'total' => 0,
            'remaining' => 0,
            'complete' => false,
            'last_result' => null,
            'last_error' => null,
            'started_at' => now()->toIso8601String(),
            'finished_at' => null,
        ], self::TTL);
    }

    /**
     * Update the progress snapshot. `$processed` is the cumulative number of
     * job posts upserted so far; `$remaining` is the number still unprocessed.
     */
    public function update(?int $processed, ?int $remaining = null): void
    {
        $state = $this->state();
        $current = max(0, (int) ($processed ?? 0));
        $estimateTotal = $remaining;

        $state['running'] = true;
        $state['complete'] = false;
        $state['last_result'] = null;
        $state['last_error'] = null;
        $state['finished_at'] = null;
        $state['current'] = $current;

        if ($estimateTotal !== null && $estimateTotal > 0) {
            $total = $current + max(0, (int) $estimateTotal);
            $state['total'] = $total;
            $state['remaining'] = max(0, $total - $current);
        } else {
            $state['total'] = 0;
            $state['remaining'] = 0;
        }

        Cache::put(self::KEY, $state, self::TTL);
    }

    public function finishSuccess(array $result): void
    {
        $state = $this->state();
        $state['running'] = false;
        $state['complete'] = true;
        $state['last_error'] = null;
        $state['last_result'] = $result;
        $state['finished_at'] = now()->toIso8601String();
        Cache::put(self::KEY, $state, self::TTL);
    }

    public function finishFailure(string $message, array $extra = []): void
    {
        $state = $this->state();
        $state['running'] = false;
        $state['complete'] = false;
        $state['last_result'] = null;
        $state['last_error'] = array_merge(['message' => $message], $extra);
        $state['finished_at'] = now()->toIso8601String();
        Cache::put(self::KEY, $state, self::TTL);
    }

    public function snapshot(): array
    {
        $state = $this->state();

        $running = (bool) ($state['running'] ?? false);
        $startedAt = $state['started_at'] ?? null;
        if ($running && $startedAt) {
            try {
                if (now()->diffInSeconds(\Illuminate\Support\Carbon::parse($startedAt)) > self::TTL) {
                    $running = false;
                }
            } catch (\Throwable $e) {
                // ignore parse issues
            }
        }

        return [
            'running' => $running,
            'current' => max(0, (int) ($state['current'] ?? 0)),
            'total' => max(0, (int) ($state['total'] ?? 0)),
            'remaining' => max(0, (int) ($state['remaining'] ?? 0)),
            'complete' => (bool) ($state['complete'] ?? false),
            'last_result' => $state['last_result'] ?? null,
            'last_error' => $state['last_error'] ?? null,
            'started_at' => $state['started_at'] ?? null,
            'finished_at' => $state['finished_at'] ?? null,
        ];
    }

    public function clear(): void
    {
        Cache::forget(self::KEY);
    }

    private function state(): array
    {
        $state = Cache::get(self::KEY);

        return is_array($state) ? $state : [
            'running' => false,
            'current' => 0,
            'total' => 0,
            'remaining' => 0,
            'complete' => false,
            'last_result' => null,
            'last_error' => null,
            'started_at' => null,
            'finished_at' => null,
        ];
    }
}
