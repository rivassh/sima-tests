<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Services\TopicAwareGuardrailManager;

/**
 * Sanitizes tool results before they are sent back to the model.
 *
 * Sends only the minimum necessary, sanitized tool result to the model.
 * Never sends raw PII, credentials, tokens, or unrelated database columns.
 * Does not log raw tool arguments or raw tool results.
 *
 * Respects guardrail settings:
 * - candidate_name_sendable_to_llm: if false, candidate names are redacted from tool results
 * - candidate_name_displayable: if false, candidate names are redacted from final responses
 */
class ToolSanitizer
{
    /**
     * Keys whose values are always redacted before the result is sent
     * to the model or logged.
     */
    protected array $sensitiveKeys = [
        'password', 'passwd', 'secret', 'token', 'api_key', 'apikey',
        'auth_token', 'bearer', 'access_token', 'refresh_token',
        'phone', 'mobile', 'email', 'national_id', 'passport',
        'credit_card', 'ssn', 'dob', 'date_of_birth',
        'full_name', 'candidate_name', 'name',
    ];

    public function __construct(
        protected TopicAwareGuardrailManager $guardrails
    ) {}

    /**
     * Sanitize a tool result payload for model consumption.
     *
     * @param  array<string, mixed>  $result
     * @param  string|null  $intent  Current conversation intent for guardrail context
     * @param  string|null  $topicSlug  Current topic slug for per-topic guardrails
     * @return array<string, mixed>
     */
    public function sanitize(array $result, ?string $intent = null, ?string $topicSlug = null): array
    {
        $sendableToLlm = $this->guardrails->isEnabledForTopic('candidate_name_sendable_to_llm', $topicSlug, $intent);

        return $this->sanitizeRecursive($result, $sendableToLlm);
    }

    /**
     * Sanitize a final assistant response for user display.
     *
     * @param  string  $content
     * @param  string|null  $intent  Current conversation intent for guardrail context
     * @param  string|null  $topicSlug  Current topic slug for per-topic guardrails
     * @return string
     */
    public function sanitizeForDisplay(string $content, ?string $intent = null, ?string $topicSlug = null): string
    {
        $displayable = $this->guardrails->isEnabledForTopic('candidate_name_displayable', $topicSlug, $intent);

        if (! $displayable) {
            $content = $this->redactCandidateNames($content);
        }

        return $content;
    }

    /**
     * Truncate a string to a maximum length, stripping PII patterns.
     */
    public function sanitizeString(string $value, int $maxLength = 500): string
    {
        $value = preg_replace('/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/u', '[email removed]', $value) ?? $value;
        $value = preg_replace('/(?<!\d)\+?\d[\d\s().-]{7,}\d(?!\d)/u', '[phone removed]', $value) ?? $value;
        $value = preg_replace('/\b(?:password|passwd|secret|token|api[_-]?key|apikey|auth[_-]?token|bearer)\b[:\s=]+[^\s,;}]+/iu', '$1 [redacted]', $value) ?? $value;

        if (mb_strlen($value) > $maxLength) {
            $value = mb_substr($value, 0, $maxLength).'...[truncated]';
        }

        return $value;
    }

    protected function sanitizeRecursive(mixed $value, bool $sendableToLlm): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $keyStr = (string) $key;
                if ($this->isSensitiveKey($keyStr)) {
                    $out[$keyStr] = '[redacted]';

                    continue;
                }
                // Special handling for candidate name fields when sendable_to_llm is false
                if (! $sendableToLlm && $this->isCandidateNameKey($keyStr)) {
                    $out[$keyStr] = '[redacted]';

                    continue;
                }
                $out[$keyStr] = $this->sanitizeRecursive($item, $sendableToLlm);
            }

            return $out;
        }

        if (is_string($value)) {
            $value = $this->sanitizeString($value);
            if (! $sendableToLlm) {
                $value = $this->redactCandidateNames($value);
            }
            return $value;
        }

        return $value;
    }

    protected function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);

        foreach ($this->sensitiveKeys as $sensitive) {
            if (str_contains($lower, $sensitive)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if a key is a candidate name field that should be redacted
     * when candidate_name_sendable_to_llm is false.
     */
    protected function isCandidateNameKey(string $key): bool
    {
        $lower = strtolower($key);

        $candidateNameKeys = [
            'full_name',
            'candidate_name',
            'name',
        ];

        foreach ($candidateNameKeys as $sensitive) {
            if (str_contains($lower, $sensitive)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Redact candidate names from a string.
     *
     * This is a best-effort approach - it looks for patterns like
     * "name": "John Doe" or candidate name fields in JSON-like strings.
     */
    protected function redactCandidateNames(string $value): string
    {
        // Redact JSON field values for candidate name keys
        $value = preg_replace(
            '/("?(?:full_name|candidate_name|name)"?\s*:\s*")([^"]+)(")/iu',
            '$1[redacted]$3',
            $value
        );

        return $value;
    }
}