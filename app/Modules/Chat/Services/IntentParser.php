<?php

namespace App\Modules\Chat\Services;

/**
 * Deterministic intent parser for JobVision chat queries.
 *
 * Mirrors cchat's intent classification with Persian patterns.
 * Used for routing, logging, and potential specialized handlers.
 */

class IntentParser
{
    protected array $patterns = [
        'active_jobs' => [
            '/موقعیت[های]?\s+(?:شغل|job|فعال|open|active|empty|available)/u',
            '/(?:شغل|job|position|post)s?\s+(?:فعال|open|active|empty|available)/u',
            '/(?:چه|what)\s+(?:شغل|job)s?\s+(?:دارد|have|are)/u',
            '/لیست\s+(?:شغل|job)s?/u',
            '/(?:جاری|موجود|مفعّل)\s+(?:شغل|job)/u',
        ],
        'candidate_search' => [
            '/نام\s+(?:کاندید|kandidat|candidate)/u',
            '/(?:پیدا|find|search)\s+(?:کاندید|candidate)/u',
            '/(?:resume|رزومه)\s+(?:کاندید|candidate)/u',
        ],
        'start_collection' => [
            '/دریافت\s+(?:دیتا|data)/u',
            '/(?:شروع|start|بازنویسی|recollect)\s+(?:دیتا|data|collection)/u',
        ],
        'periodic_collection' => [
            '/(?:زمان‌بندی|scheduled|دوره‌ای|periodic)\s+(?:دیتا|collection)/u',
        ],
    ];

    public function classify(array $messages): string
    {
        $lastUserMsg = $this->getLastUserMessage($messages);
        if (!$lastUserMsg) {
            return 'chat';
        }

        $content = $lastUserMsg['content'] ?? '';

        foreach ($this->patterns as $intent => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $content)) {
                    return $intent;
                }
            }
        }

        return 'chat';
    }

    protected function getLastUserMessage(array $messages): ?array
    {
        $userMessages = array_filter($messages, fn($m) => ($m['role'] ?? '') === 'user');
        if (empty($userMessages)) {
            return null;
        }
        return end($userMessages);
    }
}