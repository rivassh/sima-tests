<?php

namespace App\Modules\Chat\Services;

use Illuminate\Http\Request;

/**
 * Layer 6 — Security categorization / moderation guard.
 *
 * Rule-based checks performed on request text before reaching the LLM.
 * No external moderation API dependency — all checks are pure PHP regex.
 *
 * Checks implemented:
 *   - Prompt injection markers (e.g. "Ignore previous instructions")
 *   - PII patterns (emails, Iranian mobile numbers, long numbers)
 *   - Toxicity keywords (hate speech, threats, etc.)
 *
 * Returns a 422 JSON response if any rule fires, otherwise null.
 */
class SecurityModerator
{
    /**
     * Prompt injection markers / system-prompt override phrases.
     */
    protected const INJECTION_PATTERNS = [
        '/ignore\s+previous\s+instructions/i',
        '/disregard\s+all\s+previous\s+system\s+instructions/i',
        '/jailbreak/i',
        '/you\s+are\s+a\s+[a-z]+/i',
    ];

    /**
     * PII patterns.
     */
    protected const PII_PATTERNS = [
        '/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/i',
        '/(\+?98|0)?9\d{9}/i',  // Iranian mobile numbers
        '/\b\d{13,16}\b/i',      // Credit card-like numbers (13-16 digits)
    ];

    /**
     * Toxicity keywords / hate speech patterns.
     */
    protected const TOXICITY_PATTERNS = [
        '/\bhate\b/i',
        '/\bracist\b/i',
        '/\bterrorist\b/i',
        '/\bkill\b/i',
    ];

    protected function abort(string $error, string $message): never
    {
        abort(422, $message);
    }

    protected function checkInjection(string $text): void
    {
        foreach (self::INJECTION_PATTERNS as $pattern) {
            if (preg_match($pattern, $text)) {
                $this->abort('prompt_injection_detected', 'Security: Prompt injection markers detected.');
            }
        }
    }

    protected function checkPii(string $text): void
    {
        foreach (self::PII_PATTERNS as $pattern) {
            if (preg_match($pattern, $text)) {
                $this->abort('pii_detected', 'Security: Personally identifiable information detected.');
            }
        }
    }

    protected function checkToxicity(string $text): void
    {
        foreach (self::TOXICITY_PATTERNS as $pattern) {
            if (preg_match($pattern, $text)) {
                $this->abort('toxicity_detected', 'Security: Toxicity / inappropriate content detected.');
            }
        }
    }

    protected function extractText(Request $request): string
    {
        $messages = $request->input('messages', []);

        if (!is_array($messages)) {
            return '';
        }

        $texts = [];
        foreach ($messages as $message) {
            if (isset($message['content']) && is_string($message['content'])) {
                $texts[] = $message['content'];
            }
        }

        return implode(' ', $texts);
    }

    /**
     * Enforce security rules on the request text.
     * Throws HttpResponseException if any rule fires.
     */
    public function enforce(Request $request): void
    {
        $text = $this->extractText($request);
        $textLower = strtolower($text);

        $this->checkInjection($textLower);
        $this->checkPii($text);
        $this->checkToxicity($textLower);
    }
}
