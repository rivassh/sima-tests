<?php

namespace App\Services\Talent\Crawlers;

use Illuminate\Support\Facades\Cache;

/**
 * Translates JobVision collection progress into a cache-backed snapshot
 * the chat UI polls via GET /api/v1/chat/collect/status.
 *
 * Stored under the `jobvision.progress` cache key (TTL long enough to outlast
 * any in-flight collection; the per-request Lock over `jobvision.chat_collection`
 * is the hard serialization boundary so stale reads never leak across runs).
 */
class JobVisionProgressTracker
{
    private const KEY = 'jobvision.progress';

    /**
     * Update the progress snapshot. `$processed` is the cumulative number of
     * job posts upserted so far; `$remaining` is the number still unprocessed.
     * When `$remaining` is null and the caller has passed an `$estimateTotal`,
     * the caller-supplied remaining value is used as-is.
     */
    public function update(?int $processed, ?int $remaining = null): void
    {
        $estimateTotal = $remaining ?? null;

        if ($estimateTotal !== null && $estimateTotal > 0) {
            Cache::put(self::KEY, [
                'current' => $processed,
                'total' => $estimateTotal,
                'remaining' => $estimateTotal - $processed,
                'complete' => false,
            ], 3600);
            return;
        }

        Cache::put(self::KEY, [
            'current' => max(0, $processed),
            'total' => 0,
            'remaining' => 0,
            'complete' => false,
        ], 3600);
    }

    public function snapshot(): array
    {
        $state = Cache::get(self::KEY);
        if (! is_array($state) || ! isset($state['current'], $state['total'])) {
            return ['current' => 0, 'total' => 0, 'remaining' => 0, 'complete' => false];
        }

        return [
            'current' => max(0, (int) $state['current']),
            'total' => (int) ($state['total'] > 0 ? $state['total'] : 0),
            'remaining' => max(0, (int) $state['remaining']),
            'complete' => (bool) ($state['complete'] ?? false),
        ];
    }

    public function clear(): void
    {
        Cache::forget(self::KEY);
    }
}
