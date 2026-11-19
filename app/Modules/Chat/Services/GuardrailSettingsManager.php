<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Models\ChatGuardrailSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * GuardrailSettingsManager
 *
 * Provides runtime, database-backed configuration for heuristic chat
 * guardrails (PII, prompt injection, toxicity, language, FAQ fallback,
 * cost guard) with a fallback to `config/chat.php` defaults.
 *
 * Settings are cached under the `chat_guardrails` cache tag for
 * sub-millisecond retrieval on every request. Writing a setting clears
 * the tag so the next read hits the database and repopulates the cache.
 *
 * Infrastructure invariants (auth, rate limiting, security headers,
 * tool allowlist, output sanitization) are NOT managed here — they
 * remain hardcoded and immutable.
 */
class GuardrailSettingsManager
{
    /**
     * Cache tag used for all guardrail settings.
     */
    protected const CACHE_TAG = 'chat_guardrails';

    /**
     * Default TTL for cached settings (24 hours). Writes invalidate the
     * entire tag, so this is primarily a safety bound.
     */
    protected const CACHE_TTL_SECONDS = 86400;

    /**
     * Setting keys exposed in the admin UI and resolved by all().
     *
     * @var array<string>
     */
    public const ADMIN_KEYS = [
        'pii_enabled',
        'injection_enabled',
        'toxicity_enabled',
        'language_enabled',
        'faq_enabled',
        'cost_guard_enabled',
        'candidate_names_enabled',
        'candidate_name_searchable',
        'candidate_name_sendable_to_llm',
        'candidate_name_displayable',
    ];

    /**
     * Resolve a single guardrail setting.
     *
     * @param  string  $key  Setting key (e.g. 'pii_enabled')
     * @return array{key: string, is_enabled: bool, rules_json: array|null, updated_by: int|null, updated_at: string|null}
     */
    public function get(string $key): array
    {
        $cached = Cache::tags(self::CACHE_TAG)->get($key);

        if ($cached !== null) {
            return $cached;
        }

        try {
            $setting = ChatGuardrailSetting::where('key', $key)->first();
        } catch (\Throwable $e) {
            // Table may not exist yet (e.g. before migrations run). Fall back
            // to config defaults without caching so the next attempt retries.
            return $this->fallback($key);
        }

        if ($setting === null) {
            // No database row — fall back to config/chat.php defaults.
            $configDefaults = config('chat.guardrails', []);
            $isEnabled = $configDefaults[$key] ?? true;
            $rulesJson = $configDefaults[$key.'_regex'] ?? $configDefaults[$key.'_patterns'] ?? null;

            $result = [
                'key' => $key,
                'is_enabled' => (bool) $isEnabled,
                'rules_json' => $rulesJson,
                'updated_by' => null,
                'updated_at' => null,
            ];

            // Cache the fallback too so repeated misses are cheap.
            Cache::tags(self::CACHE_TAG)->put($key, $result, self::CACHE_TTL_SECONDS);

            return $result;
        }

        $result = [
            'key' => $setting->key,
            'is_enabled' => (bool) $setting->is_enabled,
            'rules_json' => $setting->rules_json,
            'updated_by' => $setting->updated_by,
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ];

        Cache::tags(self::CACHE_TAG)->put($key, $result, self::CACHE_TTL_SECONDS);

        return $result;
    }

    /**
     * Fallback to config/chat.php defaults when the database table is
     * unavailable. Not cached so the next attempt retries the database.
     *
     * @return array{key: string, is_enabled: bool, rules_json: array|null, updated_by: null, updated_at: null}
     */
    protected function fallback(string $key): array
    {
        $configDefaults = config('chat.guardrails', []);
        $isEnabled = $configDefaults[$key] ?? true;
        $rulesJson = $configDefaults[$key.'_regex'] ?? $configDefaults[$key.'_patterns'] ?? null;

        return [
            'key' => $key,
            'is_enabled' => (bool) $isEnabled,
            'rules_json' => $rulesJson,
            'updated_by' => null,
            'updated_at' => null,
        ];
    }

    /**
     * Whether a guardrail check is currently enabled.
     *
     * For `candidate_names_enabled`, an optional intent narrows the decision
     * using `rules_json.allowed_intents`: a listed intent is enabled even when
     * the global flag is off, while any other intent falls back to the global
     * flag. Keys without an allowlist ignore the intent entirely.
     *
     * The new candidate name policy keys (`candidate_name_searchable`,
     * `candidate_name_sendable_to_llm`, `candidate_name_displayable`) are
     * simple boolean flags without intent-based overrides.
     *
     * @param  string  $key  Setting key (e.g. 'pii_enabled')
     * @param  string|null  $intent  Detected conversation intent, when known
     */
    public function isEnabled(string $key, ?string $intent = null): bool
    {
        $setting = $this->get($key);

        if ($key === 'candidate_names_enabled' && $intent !== null && is_array($setting['rules_json'])) {
            $allowedIntents = $setting['rules_json']['allowed_intents'] ?? [];

            if (is_array($allowedIntents) && $allowedIntents !== [] && in_array($intent, $allowedIntents, true)) {
                return true;
            }
        }

        return $setting['is_enabled'] === true;
    }

    /**
     * Resolve all known guardrail settings.
     *
     * @return array<string, array>
     */
    public function all(): array
    {
        $settings = [];

        foreach (self::ADMIN_KEYS as $key) {
            $settings[$key] = $this->get($key);
        }

        return $settings;
    }

    /**
     * Persist a guardrail setting and invalidate the cache tag.
     *
     * @param  string  $key  Setting key
     * @param  bool  $isEnabled  Whether the check is enabled
     * @param  array|null  $rulesJson  Optional rule configuration
     * @param  int|null  $updatedBy  User ID who made the change
     */
    public function set(string $key, bool $isEnabled, ?array $rulesJson = null, ?int $updatedBy = null): void
    {
        ChatGuardrailSetting::updateOrCreate(
            ['key' => $key],
            [
                'is_enabled' => $isEnabled,
                'rules_json' => $rulesJson,
                'updated_by' => $updatedBy,
            ]
        );

        // Invalidate the entire tag so reads repopulate from the database.
        Cache::tags(self::CACHE_TAG)->flush();

        Log::info('Guardrail setting updated', [
            'key' => $key,
            'is_enabled' => $isEnabled,
            'updated_by' => $updatedBy,
        ]);
    }

    /**
     * Resolve the regex / pattern rules for a given key, merging config
     * defaults with any database overrides.
     *
     * @param  string  $key  Setting key
     * @return array<string>
     */
    public function rules(string $key): array
    {
        $configDefaults = config('chat.guardrails', []);
        $configKey = $key.'_regex';

        if (! array_key_exists($configKey, $configDefaults)) {
            $configKey = $key.'_patterns';
        }

        $rules = $configDefaults[$configKey] ?? [];

        $setting = $this->get($key);

        if ($setting['rules_json'] !== null && is_array($setting['rules_json'])) {
            $rules = array_merge($rules, $setting['rules_json']);
        }

        return array_values(array_unique($rules));
    }
}
