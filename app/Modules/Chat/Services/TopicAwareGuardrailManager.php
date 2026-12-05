<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Services\GuardrailSettingsManager;
use App\Modules\Chat\Services\TopicRegistry;

/**
 * TopicAwareGuardrailManager
 *
 * Merges global guardrail settings (from GuardrailSettingsManager) with
 * per-topic overrides (from TopicRegistry).
 *
 * Merge direction:
 * - Topic `guardrail_config` overrides `is_enabled` per key.
 * - Topic `guardrail_rules` are merged (array_merge) with global rules, not replaced.
 *
 * Intent-based checks:
 * - For candidate_name_* keys, an optional intent can override the decision
 *   using `rules_json.allowed_intents` (a listed intent is enabled even when
 *   the global flag is off).
 */
class TopicAwareGuardrailManager
{
    public function __construct(
        protected GuardrailSettingsManager $globalManager,
        protected TopicRegistry $topicRegistry
    ) {}

    /**
     * Get effective guardrail settings for a topic.
     *
     * Topic overrides win over global settings.
     *
     * @param  string|null  $topicSlug
     * @return array<string, array{key: string, is_enabled: bool, rules_json: array|null, updated_by: int|null, updated_at: string|null}>
     */
    public function getForTopic(?string $topicSlug): array
    {
        $global = $this->globalManager->all();

        if (! $topicSlug) {
            return $global;
        }

        $topicOverrides = $this->topicRegistry->getGuardrailConfig($topicSlug);
        $topicRules = $this->topicRegistry->getGuardrailRules($topicSlug);

        // Merge: topic overrides win for is_enabled
        foreach ($topicOverrides as $key => $enabled) {
            if (isset($global[$key])) {
                $global[$key]['is_enabled'] = (bool) $enabled;
            }
        }

        // Merge rules: topic rules extend global rules
        foreach ($topicRules as $key => $rules) {
            if (isset($global[$key])) {
                $globalRules = $global[$key]['rules_json'] ?? [];
                if (is_array($rules) && is_array($globalRules)) {
                    $global[$key]['rules_json'] = array_merge($globalRules, $rules);
                } elseif (is_array($rules)) {
                    $global[$key]['rules_json'] = $rules;
                }
            }
        }

        return $global;
    }

    /**
     * Get guardrail rules for a topic (separate from enable/disable).
     *
     * @param  string  $key  Setting key
     * @param  string|null  $topicSlug
     * @return array<string, mixed>
     */
    public function getRulesForTopic(string $key, ?string $topicSlug = null): array
    {
        $settings = $this->getForTopic($topicSlug);
        return $settings[$key]['rules_json'] ?? [];
    }

    /**
     * Check if a guardrail is enabled for a topic (+ intent).
     *
     * Supports intent-based checks for candidate_name_* guardrails:
     * - `candidate_names_enabled` checks `rules_json.allowed_intents`
     * - `candidate_name_sendable_to_llm` checks `rules_json.allowed_intents`
     * - `candidate_name_displayable` checks `rules_json.allowed_intents`
     * - `candidate_name_searchable` checks `rules_json.allowed_intents`
     *
     * @param  string  $key  Setting key
     * @param  string|null  $topicSlug
     * @param  string|null  $intent
     */
    public function isEnabledForTopic(string $key, ?string $topicSlug = null, ?string $intent = null): bool
    {
        $settings = $this->getForTopic($topicSlug);
        $setting = $settings[$key] ?? ['is_enabled' => true];

        // Intent-based checks for candidate name guardrails
        $candidateNameKeys = [
            'candidate_names_enabled',
            'candidate_name_searchable',
            'candidate_name_sendable_to_llm',
            'candidate_name_displayable',
        ];

        if (in_array($key, $candidateNameKeys, true)
            && $intent !== null
            && is_array($setting['rules_json'])) {
            $allowedIntents = $setting['rules_json']['allowed_intents'] ?? [];
            if (is_array($allowedIntents) && $allowedIntents !== [] && in_array($intent, $allowedIntents, true)) {
                return true;
            }
        }

        return $setting['is_enabled'] === true;
    }
}