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
        $enabled = DB::table('topics')->where('enabled', true)->pluck('slug')->flip()->all();
        return array_filter($config, fn($t, $slug) => isset($enabled[$slug]), ARRAY_FILTER_USE_BOTH);
    }

    public function get(string $slug): ?array
    {
        $topics = config('topics.topics', []);
        return $topics[$slug] ?? null;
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
}
