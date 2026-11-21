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
            $topics[$row->slug] = $this->normalizeRow($row);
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
        $defaults = (array) (config("topics.topics.{$row->slug}", []));

        return [
            'label' => $row->label ?? ($defaults['label'] ?? $row->slug),
            'description' => $row->description ?? ($defaults['description'] ?? null),
            'icon' => $row->icon ?? ($defaults['icon'] ?? null),
            'sort_order' => (int) ($row->sort_order ?? $defaults['sort_order'] ?? 0),
            'default_collection' => $this->pickNonEmpty($row->default_collection, $defaults['default_collection'] ?? null),
            'collections' => $this->pickNonEmptyList($this->decodeJson($row->collections ?? null), $defaults['collections'] ?? []),
            'allowed_tools' => $this->pickNonEmptyList($this->decodeJson($row->allowed_tools ?? null), $defaults['allowed_tools'] ?? []),
            'examples' => $this->pickNonEmptyList($this->decodeJson($row->examples ?? null), $defaults['examples'] ?? []),
            'prompt_base_slug' => $this->pickNonEmpty($row->prompt_base_slug, $defaults['prompt_base_slug'] ?? null),
            'prompt_classifier_slug' => $this->pickNonEmpty($row->prompt_classifier_slug, $defaults['prompt_classifier_slug'] ?? null),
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
}
