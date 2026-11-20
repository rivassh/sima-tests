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
        return [
            'label' => $row->label,
            'description' => $row->description,
            'icon' => $row->icon,
            'sort_order' => (int) ($row->sort_order ?? 0),
            'default_collection' => $row->default_collection,
            'collections' => $this->decodeJson($row->collections ?? null),
            'allowed_tools' => $this->decodeJson($row->allowed_tools ?? null),
            'examples' => $this->decodeJson($row->examples ?? null),
            'prompt_base_slug' => $row->prompt_base_slug,
            'prompt_classifier_slug' => $row->prompt_classifier_slug,
        ];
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
