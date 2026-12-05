<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TopicRegistry
{
    public function all(): array
    {
        $config = config('topics.topics', []);
        if (!config('chat.topics_enabled', true)) {
            return [];
        }
        if (!Schema::hasTable('topics')) {
            return $config;
        }

        $rows = DB::table('topics')->where('enabled', true)->orderBy('sort_order')->get();

        if ($rows->isEmpty()) {
            return $config;
        }

        $topics = [];
        foreach ($rows as $row) {
            $topics[($row->slug ?? null)] = $this->normalizeRow($row);
        }

        return $topics;
    }

    public function get(string $slug): ?array
    {
        $config = config('topics.topics', []);
        if (!Schema::hasTable('topics')) {
            return $config[$slug] ?? null;
        }

        $row = DB::table('topics')->where('slug', $slug)->first();
        if ($row === null) {
            return $config[$slug] ?? null;
        }

        return $this->normalizeRow($row);
    }

    public function resolveCollection(string $topic, array $messages, ?string $explicit = null): string
    {
        if ($explicit !== null && $explicit !== '') {
            return $explicit;
        }
        $def = $this->get($topic);
        return (string) ($def['default_collection'] ?? config('chat.rag.auto_context_collection', 'jobvision-chat'));
    }

    public function firstEnabledSlug(): string
    {
        $all = $this->all();
        return array_key_first($all) ?? 'recruitment';
    }

    protected function normalizeRow(mixed $row): array
    {
        // A DB row overrides config, but an empty/missing DB column must inherit
        // the config default for that slug instead of shadowing it. Without
        // this, a row created with a blank `allowed_tools` silently exposes NO
        // tools (buildAllowedTools treats an empty allowlist as "none") even
        // though config/topics.php defines a proper toolset for the slug.
        $defaults = (array) (config("topics.topics.{($row->slug ?? null)}", []));

        return [
            'label' => ($row->label ?? null) ?? ($defaults['label'] ?? ($row->slug ?? null)),
            'description' => ($row->description ?? null) ?? ($defaults['description'] ?? null),
            'icon' => ($row->icon ?? null) ?? ($defaults['icon'] ?? null),
            'sort_order' => (int) (($row->sort_order ?? null) ?? $defaults['sort_order'] ?? 0),
            'default_collection' => $this->pickNonEmpty(($row->default_collection ?? null), $defaults['default_collection'] ?? null),
            'collections' => $this->pickNonEmptyList($this->decodeJson(($row->collections ?? null) ?? null), $defaults['collections'] ?? []),
            'allowed_tools' => $this->pickNonEmptyList($this->decodeJson(($row->allowed_tools ?? null) ?? null), $defaults['allowed_tools'] ?? []),
            'examples' => $this->pickNonEmptyList($this->decodeJson(($row->examples ?? null) ?? null), $defaults['examples'] ?? []),
            'prompt_base_slug' => $this->pickNonEmpty(($row->prompt_base_slug ?? null), $defaults['prompt_base_slug'] ?? null),
            'prompt_classifier_slug' => $this->pickNonEmpty(($row->prompt_classifier_slug ?? null), $defaults['prompt_classifier_slug'] ?? null),

            // NEW: Guardrail config (boolean enable/disable)
            'guardrail_config' => $this->pickNonEmptyList($this->decodeJson(($row->guardrail_config ?? null) ?? null), $defaults['guardrail_config'] ?? []),

            // NEW: Guardrail rules (patterns, regex, etc.)
            'guardrail_rules' => $this->pickNonEmptyList($this->decodeJson(($row->guardrail_rules ?? null) ?? null), $defaults['guardrail_rules'] ?? []),

            // NEW: Chat actions panel config
            'chat_actions_config' => $this->pickNonEmptyList($this->decodeJson(($row->chat_actions_config ?? null) ?? null), $defaults['chat_actions_config'] ?? []),

            // NEW: Plugin metadata
            'source' => $this->pickNonEmpty(($row->source ?? null), $defaults['source'] ?? 'admin'),
            'package_name' => $this->pickNonEmpty(($row->package_name ?? null), $defaults['package_name'] ?? null),
        ];
    }

    /**
     * Return $primary when it is a non-empty string, otherwise $fallback.
     */
    protected function pickNonEmpty(mixed $primary, mixed $fallback): mixed
    {
        return (is_string($primary) && $primary !== '') ? $primary : $fallback;
    }

    /**
     * Return $primary when it is a non-empty array, otherwise $fallback.
     *
     * @param  array<int, mixed>  $primary
     * @param  array<int, mixed>  $fallback
     * @return array<int, mixed>
     */
    protected function pickNonEmptyList(array $primary, array $fallback): array
    {
        return $primary !== [] ? $primary : $fallback;
    }

    protected function decodeJson(?string $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Return the per-topic guardrail config (boolean enable/disable overrides).
     *
     * @param  string  $slug
     * @return array<string, bool>
     */
    public function getGuardrailConfig(string $slug): array
    {
        $topic = $this->get($slug);
        return $topic['guardrail_config'] ?? [];
    }

    /**
     * Return the per-topic guardrail rules (patterns, regex, etc.).
     *
     * @param  string  $slug
     * @return array<string, mixed>
     */
    public function getGuardrailRules(string $slug): array
    {
        $topic = $this->get($slug);
        return $topic['guardrail_rules'] ?? [];
    }

    /**
     * Return the per-topic chat actions panel config (the ⋯ menu).
     *
     * Falls back to config('chat.default_actions', []) when the topic has no
     * specific config defined.
     *
     * @param  string  $slug
     * @return array<string, mixed>
     */
    public function getChatActionsConfig(string $slug): array
    {
        $topic = $this->get($slug);
        $config = $topic['chat_actions_config'] ?? null;

        if (is_array($config) && $config !== []) {
            return $config;
        }

        return config('chat.default_actions', []);
    }

    /**
     * Return all topics with their full configs (including JSON columns).
     *
     * @return array<string, array>
     */
    public function getAllWithConfigs(): array
    {
        return $this->all();
    }

    /**
     * Invalidate the cached topic registry so the next read hits the DB.
     */
    public function invalidateCache(): void
    {
        // TopicRegistry reads directly from DB on every call (no long-lived
        // cache), but if a cache layer is ever introduced this is the hook
        // to flush it. No-op for now.
    }
}
