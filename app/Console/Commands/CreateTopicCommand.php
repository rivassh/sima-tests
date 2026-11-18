<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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

        $configTopics = array_keys(config('topics.topics', []));
        $collections = array_keys(config('collections', []));

        $slug = $this->resolveSlug($configTopics);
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

        $defaultCollection = $this->choice('Default collection', $collections, $collections[0] ?? null);
        if (! in_array($defaultCollection, $collections, true)) {
            $this->error('Default collection must be one of: '.implode(', ', $collections));

            return self::FAILURE;
        }

        $topicCollections = $this->choice('Collections', $collections, null, null, true);
        if (! is_array($topicCollections)) {
            $topicCollections = [];
        }

        $allowedTools = $this->parseList((string) $this->ask('Allowed tools (comma-separated)'));
        $examples = $this->parseList((string) $this->ask('Examples (comma-separated)'));

        $record = [
            'label' => $label,
            'description' => $description === '' ? null : $description,
            'icon' => $icon === '' ? null : $icon,
            'enabled' => (bool) $enabled,
            'sort_order' => $sortOrder,
            'default_collection' => $defaultCollection === '' ? null : $defaultCollection,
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

        $this->printConfigSnippet($slug, $record, $topicCollections, $allowedTools, $examples);

        return self::SUCCESS;
    }

    protected function resolveSlug(array $configTopics): ?string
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

        if (in_array($slug, $configTopics, true)) {
            $this->error("Topic '{$slug}' already exists in config.");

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

    protected function printConfigSnippet(string $slug, array $record, array $collections, array $tools, array $examples): void
    {
        $this->line('');
        $this->info('To sync this topic into config/topics.php, paste the following into the `topics` array:');
        $this->line('');
        $this->line("    '{$slug}' => [");
        $this->line("        'label' => ".var_export($record['label'], true).',');
        $this->line("        'description' => ".var_export($record['description'], true).',');
        $this->line("        'icon' => ".var_export($record['icon'], true).',');
        $this->line("        'sort_order' => ".var_export($record['sort_order'], true).',');
        $this->line("        'default_collection' => ".var_export($record['default_collection'], true).',');
        $this->line("        'collections' => ".var_export($collections, true).',');
        $this->line("        'allowed_tools' => ".var_export($tools, true).',');
        $this->line("        'examples' => ".var_export($examples, true).',');
        $this->line('    ],');
        $this->line('');
    }
}
