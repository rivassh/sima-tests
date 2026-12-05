<?php

namespace App\Modules\Chat\Services;

/**
 * Canonical, deterministic progress-status vocabulary for chat turns.
 *
 * Every SSE `status` event emitted by ChatQueryService must use a `step`
 * declared here. Status text is server-defined and derived only from known
 * pipeline phases and already-safe metadata (chunk counts, allowlisted tool
 * labels). It is NEVER derived from model output, reasoning, or free-form
 * LLM text, so no chain-of-thought can leak through a "progress" label.
 *
 * Hard rule: this class never touches, paraphrases, or summarizes model
 * reasoning. Unknown steps fall back to a safe default label.
 */
class ProgressStatus
{
    /**
     * Canonical step ids and their safe, server-defined labels.
     *
     * Keys are step ids; values are human-readable, Persian-first labels.
     * The service may override `message` at emit time with a templated safe
     * string, but the step id must always come from this map.
     */
    public const STEPS = [
        'reviewing' => 'در حال بررسی درخواست...',
        'retrieving_context' => 'در حال جستجو در منابع مرتبط...',
        'context_ready' => 'اطلاعات مرتبط آماده شد',
        'tool_running' => 'در حال انجام: {tool_label}',
        'tool_done' => 'مرحله تکمیل شد',
        'synthesizing' => 'در حال آماده‌سازی پاسخ...',
        'finalizing' => 'در حال نگارش پاسخ نهایی...',
    ];

    /**
     * Allowlisted tool display labels keyed by tool name.
     *
     * Only tools present here may surface their label inside a status
     * `meta.tool_label`. Raw tool arguments and sensitive result bodies are
     * never included. Unknown tools fall back to a generic, safe label.
     */
    public const TOOL_LABELS = [
        'candidates' => 'جست‌وجوی پروفایل‌های کارجویان',
        'screen_candidate' => 'ارزیابی شواهد پروفایل‌ها',
        'retrieve_context' => 'بازیابی اطلاعات مرتبط',
        'render_dynamic_ui' => 'آماده‌سازی نمای مرتبط',
    ];

    /**
     * Safe default label used when an unknown/unexpected step arrives.
     */
    public const DEFAULT_LABEL = 'در حال پردازش...';

    /**
     * Server-defined fallback answer used when forced synthesis yields no
     * usable content but tool results are available. Never derived from model
     * output or raw tool arguments — only allowlisted tool labels are
     * referenced by the caller.
     */
    public const FORCED_SYNTHESIS_FALLBACK = 'پاسخ نهایی بر اساس نتایج انجام‌شده تهیه شد.';

    /**
     * Return the safe label for a canonical step id.
     */
    public static function label(string $step): string
    {
        return self::STEPS[$step] ?? self::DEFAULT_LABEL;
    }

    /**
     * Return the allowlisted display label for a tool, or null when the tool
     * is not allowlisted for status display.
     */
    public static function toolLabel(string $tool): ?string
    {
        return self::TOOL_LABELS[$tool] ?? null;
    }

    /**
     * Build a safe status event payload.
     *
     * @param  string  $step  Canonical step id from self::STEPS.
     * @param  string|null  $message  Optional explicit safe message (server-defined).
     * @param  array  $meta  Optional safe metadata (only allowlisted keys).
     * @return array{step:string, message:string, meta?:array}
     */
    public static function event(string $step, ?string $message = null, array $meta = []): array
    {
        $payload = [
            'step' => $step,
            'message' => $message ?? self::label($step),
        ];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return $payload;
    }

    /**
     * Names of fields that must NEVER appear in a status or assistant event,
     * regardless of what upstream sends. Used as a guard by the service.
     */
    public const FORBIDDEN_FIELDS = [
        'reasoning',
        'reasoning_content',
        'reasoning_details',
        'thought',
        'thoughts',
        'internal_thought',
        'analysis',
        'chain_of_thought',
        'cot',
    ];

    /**
     * Strip any forbidden reasoning-like keys from a payload array, in place.
     *
     * @param  array  $payload
     * @return array
     */
    public static function stripReasoningFields(array $payload): array
    {
        foreach (self::FORBIDDEN_FIELDS as $field) {
            unset($payload[$field]);
        }

        return $payload;
    }

    /**
     * Whether a given payload key is a forbidden reasoning field.
     */
    public static function isForbiddenField(string $key): bool
    {
        return in_array(strtolower($key), array_map('strtolower', self::FORBIDDEN_FIELDS), true);
    }
}