<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

use App\Modules\Chat\Contracts\CollectionRegistryInterface;

class CreateTopicCommand extends Command
{
    protected $signature = 'topics:create {slug? : The topic slug (auto-slugged if omitted)}';

    protected $description = 'Interactively create a chat topic and store it in the topics table';

    public function handle(): int
    {
        if (! Schema::hasTable('topics')) {
            $this->error('The `topics` table does not exist. Run `php artisan migrate` first.');

            return self::FAILURE;
        }

        $configCollections = array_keys(config('collections', []));

        // Merge config-backed collections with DB-only collections (e.g. external).
        $registry = app(CollectionRegistryInterface::class);
        $allCollections = array_unique(array_merge(
            $configCollections,
            array_keys($registry->all())
        ));
        sort($allCollections);

        $slug = $this->resolveSlug();
        if ($slug === null) {
            return self::FAILURE;
        }

        $label = $this->ask('Label');
        if (trim($label) === '') {
            $this->error('Label is required.');

            return self::FAILURE;
        }

        $description = trim((string) $this->ask('Description'));
        $icon = trim((string) $this->ask('Icon'));
        $enabled = $this->confirm('Enabled?', true);

        $sortOrder = (int) $this->ask('Sort order', (string) $this->nextSortOrder());

        $defaultCollection = $this->choice('Default collection', $allCollections, $allCollections[0] ?? null);
        if (! in_array($defaultCollection, $allCollections, true)) {
            $this->error('Default collection must be one of: '.implode(', ', $allCollections));

            return self::FAILURE;
        }

        $topicCollections = $this->choice('Collections', $allCollections, null, null, true);
        if (! is_array($topicCollections)) {
            $topicCollections = [];
        }

        $allowedTools = $this->parseList((string) $this->ask('Allowed tools (comma-separated)'));
        $examples = $this->parseList((string) $this->ask('Examples (comma-separated)'));

        $promptBaseSlug = trim((string) $this->ask('Prompt base slug', 'base.persona'));
        $promptClassifierSlug = trim((string) $this->ask('Prompt classifier slug', 'classifier.intent'));

        $record = [
            'label' => $label,
            'description' => $description === '' ? null : $description,
            'icon' => $icon === '' ? null : $icon,
            'enabled' => (bool) $enabled,
            'sort_order' => $sortOrder,
            'default_collection' => $defaultCollection === '' ? null : $defaultCollection,
            'collections' => json_encode($topicCollections, JSON_UNESCAPED_UNICODE),
            'allowed_tools' => json_encode($allowedTools, JSON_UNESCAPED_UNICODE),
            'examples' => json_encode($examples, JSON_UNESCAPED_UNICODE),
            'prompt_base_slug' => $promptBaseSlug === '' ? null : $promptBaseSlug,
            'prompt_classifier_slug' => $promptClassifierSlug === '' ? null : $promptClassifierSlug,
        ];

        if (DB::table('topics')->where('slug', $slug)->exists()) {
            DB::table('topics')->where('slug', $slug)->update(
                array_merge($record, ['updated_at' => now()])
            );
            $this->info("Topic '{$slug}' updated.");
        } else {
            DB::table('topics')->insert(array_merge($record, [
                'slug' => $slug,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
            $this->info("Topic '{$slug}' created.");
        }

        $this->info("Stored in the topics table. It will appear in the chat topic picker automatically.");

        return self::SUCCESS;
    }

    protected function resolveSlug(): ?string
    {
        $slug = Str::slug((string) $this->argument('slug'));

        if ($slug === '') {
            $slug = Str::slug((string) $this->ask('Slug'));
        }

        if ($slug === '') {
            $this->error('Slug is required.');

            return null;
        }

        if (! preg_match('/^[a-z0-9_-]+$/', $slug)) {
            $this->error('Slug must contain only lowercase letters, numbers, dashes, and underscores.');

            return null;
        }

        return $slug;
    }

    protected function nextSortOrder(): int
    {
        $max = DB::table('topics')->max('sort_order');

        return max((int) $max, 0) + 1;
    }

    protected function parseList(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn ($item) => $item !== ''));
    }
}
