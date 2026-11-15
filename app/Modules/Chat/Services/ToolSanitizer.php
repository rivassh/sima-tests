<?php

namespace App\Modules\Chat\Services;

/**
 * Sanitizes tool results before they are sent back to the model.
 *
 * Sends only the minimum necessary, sanitized tool result to the model.
 * Never sends raw PII, credentials, tokens, or unrelated database columns.
 * Does not log raw tool arguments or raw tool results.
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

    /**
     * Sanitize a tool result payload for model consumption.
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public function sanitize(array $result): array
    {
        return $this->sanitizeRecursive($result);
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

    protected function sanitizeRecursive(mixed $value): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $keyStr = (string) $key;
                if ($this->isSensitiveKey($keyStr)) {
                    $out[$keyStr] = '[redacted]';

                    continue;
                }
                $out[$keyStr] = $this->sanitizeRecursive($item);
            }

            return $out;
        }

        if (is_string($value)) {
            return $this->sanitizeString($value);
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
}
