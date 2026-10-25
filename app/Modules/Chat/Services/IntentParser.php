<?php

namespace App\Modules\Chat\Services;

/**
 * Deterministic intent parser for JobVision chat queries.
 *
 * Mirrors cchat's intent classification with Persian patterns.
 * Used for routing, logging, and potential specialized handlers.
 *
 * `classify()` returns an associative array so callers read the intent name
 * from `$result['intent']` and the knowledge collection to ground the answer
 * with from `$result['collection']`.
 */

class IntentParser
{
    /**
     * Intent -> collection routing table.
     *
     * Intents listed here are grounded with the matching collection from
     * config/collections.php. Intents absent from the table are answered
     * from the LLM alone (collection = null).
     */
    protected array $intentCollections = [
        'candidate_search' => 'candidates',
        'active_jobs' => 'jobvision-chat',
    ];

    protected array $patterns = [
        'active_jobs' => [
            '/موقعیت[های]?\s+(?:شغل|job|فعال|open|active|empty|available)/u',
            '/(?:شغل|job|position|post)s?\s+(?:فعال|open|active|empty|available)/u',
            '/(?:چه|what)\s+(?:شغل|job)s?\s+(?:دارد|have|are)/u',
            '/لیست\s+(?:شغل|job)s?/u',
            '/(?:جاری|موجود|مفعّل)\s+(?:شغل|job)/u',
        ],
        'candidate_search' => [
            '/نام\s+(?:کاندید|kandidat|candidate)/iu',
            '/(?:پیدا|find|search)\s+(?:کاندید|candidate)/iu',
            '/(?:resume|رزومه)\s+(?:کاندید|candidate)/iu',
            '/(?:کاندید|candidate)\s+(?:چیست|چه کسی|who\s+is)/iu',
            '/(?:کاندید|candidate)s?\s+(?:مربوط|relevant|matching|مطابق)/iu',
            '/کارجو/iu',
            '/کاندید/iu',
            '/مهندس\s+مکانیک/iu',
            '/فشار\s+بالا/iu',
            '/hpht/iu',
            '/پایپینگ/iu',
            '/piping/iu',
            '/مهندس\s+فشار/iu',
            '/high\s*pressure/iu',
        ],
        'start_collection' => [
            '/دریافت\s+(?:دیتا|data)/u',
            '/(?:شروع|start|بازنویسی|recollect)\s+(?:دیتا|data|collection)/u',
        ],
        'periodic_collection' => [
            '/(?:زمان‌بندی|scheduled|دوره‌ای|periodic)\s+(?:دیتا|collection)/u',
        ],
    ];

    /**
     * Classify the last user message and return routing metadata.
     *
     * @param  array<int,array<string,mixed>>  $messages
     * @return array{intent: string, collection: ?string, query: ?string}
     */
    public function classify(array $messages): array
    {
        $lastUserMsg = $this->getLastUserMessage($messages);

        if (! $lastUserMsg) {
            return ['intent' => 'chat', 'collection' => null, 'query' => null];
        }

        $content = (string) ($lastUserMsg['content'] ?? '');

        foreach ($this->patterns as $intent => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $content)) {
                    return [
                        'intent' => $intent,
                        'collection' => $this->intentCollections[$intent] ?? null,
                        'query' => $content,
                    ];
                }
            }
        }

        return ['intent' => 'chat', 'collection' => null, 'query' => $content];
    }

    /**
     * Resolve the collection a chat turn should be grounded with.
     *
     * Precedence: an explicit collection from the caller (e.g. the UI topic
     * picker) wins, then the intent-derived collection, then the configured
     * default. The intent mapping is what lets a question about a candidate
     * reach the `candidates` corpus instead of always hitting job posts.
     *
     * @param  array<int,array<string,mixed>>  $messages
     */
    public function resolveCollection(array $messages, ?string $explicit = null): string
    {
        if ($explicit !== null && $explicit !== '') {
            return $explicit;
        }

        $intent = $this->classify($messages);

        return $intent['collection']
            ?? (string) config('chat.rag.auto_context_collection', 'jobvision-chat');
    }

    protected function getLastUserMessage(array $messages): ?array
    {
        $userMessages = array_filter($messages, fn ($m) => ($m['role'] ?? '') === 'user');

        if (empty($userMessages)) {
            return null;
        }

        return end($userMessages);
    }
}
