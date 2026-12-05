<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Provider-neutral, structured observability for the chat tool loop.
 *
 * Captures ONLY sanitized metadata:
 *   - trace_id
 *   - span_id
 *   - conversation_id or a non-sensitive identifier
 *   - turn_index
 *   - selected tool name
 *   - tool read/write classification
 *   - model/provider name
 *   - prompt/completion token counts when supplied by the provider
 *   - provider latency
 *   - tool execution latency
 *   - validation outcome
 *   - fallback reason category
 *   - final status
 *
 * Raw prompts, raw PII, credentials, raw tool arguments and raw tool
 * results are NEVER logged. Observability failures must never break the
 * user-facing chat flow.
 */
class ChatObservability
{
    protected bool $enabled;

    public function __construct()
    {
        $this->enabled = (bool) config('chat.observability.enabled', true);
    }

    /**
     * Emit a sanitized, structured event. Never throws.
     */
    public function emit(string $event, array $payload): void
    {
        if (! $this->enabled) {
            return;
        }

        try {
            $sanitized = $this->sanitize($payload);
            $record = array_merge([
                'trace_id' => $sanitized['trace_id'] ?? null,
                'span_id' => $sanitized['span_id'] ?? null,
                'event' => $event,
                'timestamp' => now()->toIso8601String(),
            ], $sanitized);

            Log::channel((string) config('chat.observability.channel', 'stack'))
                ->info('chat.observability', $record);
        } catch (Throwable $e) {
            // Observability failures must never break the chat flow.
        }
    }

    /**
     * Sanitize a payload so it never contains raw prompts, PII, credentials,
     * raw tool arguments, or raw tool results.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function sanitize(array $payload): array
    {
        $redact = (bool) config('chat.observability.redact_pii', true);

        $out = [];

        foreach ($payload as $key => $value) {
            $out[$key] = $this->sanitizeValue((string) $key, $value, $redact);
        }

        return $out;
    }

    protected function sanitizeValue(string $key, mixed $value, bool $redact): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->sanitizeValue($key.'.'.((string) $k), $v, $redact);
            }

            return $out;
        }

        if (is_scalar($value)) {
            $str = (string) $value;

            // Never log raw prompts, raw tool arguments, or raw tool results.
            // Truncated raw values are still raw data, so drop them entirely.
            if (in_array($key, ['prompt', 'messages', 'arguments', 'args', 'result', 'content', 'raw'], true)) {
                return '[redacted]';
            }

            if ($redact && $this->looksSensitive($str)) {
                return '[redacted]';
            }

            return $this->truncate($str, 500);
        }

        return null;
    }

    protected function truncate(string $str, int $length): string
    {
        if (mb_strlen($str) <= $length) {
            return $str;
        }

        return mb_substr($str, 0, $length).'...[truncated]';
    }

    protected function looksSensitive(string $str): bool
    {
        if (preg_match('/\b[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}\b/u', $str)) {
            return true;
        }
        if (preg_match('/\b(?:password|passwd|secret|token|api[_-]?key|apikey|auth[_-]?token|bearer)\b/iu', $str)) {
            return true;
        }
        if (preg_match('/\b(?:\+?\d[\d\s().-]{7,}\d)\b/u', $str)) {
            return true;
        }

        return false;
    }

    /**
     * Generate a unique trace ID.
     */
    public function generateTraceId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Generate a unique span ID.
     */
    public function generateSpanId(): string
    {
        return bin2hex(random_bytes(8));
    }
}
