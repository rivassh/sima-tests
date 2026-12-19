<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;

/**
 * Layer — Cost/Budget Guard
 *
 * Tracks token usage per user per day against a configurable budget.
 * Rejects streaming requests before the SSE connection opens if budget exceeded.
 *
 * Budget keyed by user ID (authenticated) or IP (anonymous).
 * Uses Laravel Cache for cross-process sharing (Octane/multi-worker).
 *
 * Configuration (config/chat.php 'cost_guard' section):
 *   - daily_limit: hard daily token limit per user/IP (default 100000)
 *   - cost_per_1k_tokens: estimated cost per 1k tokens (default 0.002)
 */
class CostBudgetGuard
{
    public const DEFAULT_DAILY_LIMIT = 100000; // 100k tokens/day
    public const DEFAULT_COST_PER_1K_TOKENS = 0.002; // $0.002/1k tokens (approximate)

    protected int $dailyLimit;
    protected float $costPer1kTokens;

    public function __construct(
        ?int $dailyLimit = null,
        ?float $costPer1kTokens = null
    ) {
        $costGuardConfig = config('chat.cost_guard', []);
        $this->dailyLimit = $dailyLimit ?? $costGuardConfig['daily_limit'] ?? self::DEFAULT_DAILY_LIMIT;
        $this->costPer1kTokens = $costPer1kTokens ?? $costGuardConfig['cost_per_1k_tokens'] ?? self::DEFAULT_COST_PER_1K_TOKENS;
    }

    /**
     * Check if user has remaining budget. Returns error array if exceeded, null if OK.
     */
    public function enforce(Request $request): ?array
    {
        $user = $request->user();
        $key = $user?->id ? ('cost:user:' . $user->id) : ('cost:ip:' . $request->ip());

        $today = now()->format('Y-m-d');
        $cacheKey = "{$key}:{$today}";

        $used = Cache::get($cacheKey, 0);

        if ($used >= $this->dailyLimit) {
            return [
                'error' => 'budget_exceeded',
                'message' => "Daily token budget of {$this->dailyLimit} tokens exceeded. Reset at midnight.",
                'used' => $used,
                'limit' => $this->dailyLimit,
            ];
        }

        return null;
    }

    /**
     * Record token usage after a successful completion.
     */
    public function recordUsage(Request $request, int $tokensUsed): void
    {
        $user = $request->user();
        $key = $user?->id ? ('cost:user:' . $user->id) : ('cost:ip:' . $request->ip());

        $today = now()->format('Y-m-d');
        $cacheKey = "{$key}:{$today}";

        // Increment with TTL until end of day
        $ttl = now()->endOfDay()->diffInSeconds(now());
        Cache::increment($cacheKey, $tokensUsed, $ttl);
    }

    /**
     * Estimate tokens from a chat completion request (rough approximation).
     */
    public function estimateTokens(Request $request): int
    {
        $messages = $request->input('messages', []);
        $totalChars = 0;

        foreach ($messages as $msg) {
            if (isset($msg['content']) && is_string($msg['content'])) {
                $totalChars += strlen($msg['content']);
            }
        }

        // Rough estimate: ~4 chars per token for mixed Persian/English
        $estimated = max(1, (int) ($totalChars / 4));

        // Add max_tokens if specified
        if ($request->filled('max_tokens')) {
            $estimated = max($estimated, (int) $request->input('max_tokens'));
        }

        return $estimated;
    }
}