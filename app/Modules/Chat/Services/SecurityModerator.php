<?php

namespace App\Modules\Chat\Services;

use Illuminate\Http\Request;

/**
 * Layer 6 — Security categorization / moderation guard.
 *
 * Rule-based checks performed on request text before reaching the LLM.
 * All checks are driven by GuardrailSettingsManager (database-backed with
 * config/chat.php fallback), so heuristic filters can be toggled at runtime
 * via /admin/guardrails without code changes.
 *
 * Checks implemented:
 *   - Prompt injection markers (configurable regex list)
 *   - PII patterns (email, Iranian mobile, Iranian national code)
 *   - Toxicity keywords (configurable regex list)
 *
 * Numeric whitelisting: standalone port numbers and measurements with units
 * (e.g. "10000 psi", "8000") are excluded from PII matching so ordinary
 * numeric chat content is not rejected.
 *
 * Returns a 422 JSON response if any enabled rule fires, otherwise null.
 */
class SecurityModerator
{
    /**
     * Numeric port numbers that are safe to allow (never treated as PII).
     *
     * @var array<string>
     */
    protected const NUMERIC_WHITELIST_PORTS = ['80', '443', '8000', '5173', '5432', '6379'];

    /**
     * Measurement-unit pattern that exempts a numeric match from PII (e.g.
     * "10000 psi", "3 bar", "95 percent", "256 mb").
     */
    protected const NUMERIC_METRICS_PATTERN = '/\d+\s*(psi|bar|kpa|mpa|°c|°f|percent|%|kg|g|mb|gb|tb)\b/i';

    protected GuardrailSettingsManager $settings;

    public function __construct(GuardrailSettingsManager $settings)
    {
        $this->settings = $settings;
    }

    protected function abort(string $error, string $message): never
    {
        abort(422, $message);
    }

    protected function checkInjection(string $text): void
    {
        if (! $this->settings->isEnabled('injection_enabled')) {
            return;
        }

        foreach ($this->settings->rules('injection') as $pattern) {
            if (preg_match($pattern, $text)) {
                $this->abort('prompt_injection_detected', 'Security: Prompt injection markers detected.');
            }
        }
    }

    protected function checkPii(string $text): void
    {
        if (! $this->settings->isEnabled('pii_enabled')) {
            return;
        }

        foreach ($this->settings->rules('pii') as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) > 0) {
                foreach ($matches[0] as $match) {
                    $matched = $match[0];

                    // Numeric whitelist: standalone ports and measurements are
                    // not PII even if they match a numeric pattern.
                    if ($this->isNumericWhitelisted($matched)) {
                        continue;
                    }

                    $this->abort('pii_detected', 'Security: Personally identifiable information detected.');
                }
            }
        }
    }

    protected function checkToxicity(string $text): void
    {
        if (! $this->settings->isEnabled('toxicity_enabled')) {
            return;
        }

        foreach ($this->settings->rules('toxicity') as $pattern) {
            if (preg_match($pattern, $text)) {
                $this->abort('toxicity_detected', 'Security: Toxicity / inappropriate content detected.');
            }
        }
    }

    /**
     * Determine whether a matched numeric token is whitelisted and should
     * not trigger PII.
     *
     * @param  string  $matched  The matched substring
     */
    protected function isNumericWhitelisted(string $matched): bool
    {
        // Pure numeric: whitelist known ports.
        if (ctype_digit($matched)) {
            return in_array($matched, self::NUMERIC_WHITELIST_PORTS, true);
        }

        // Number followed by a measurement unit (e.g. "10000 psi").
        if (preg_match(self::NUMERIC_METRICS_PATTERN, $matched)) {
            return true;
        }

        return false;
    }

    protected function extractText(Request $request): string
    {
        $messages = $request->input('messages', []);

        if (! is_array($messages)) {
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
     * Throws HttpResponseException if any enabled rule fires.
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
