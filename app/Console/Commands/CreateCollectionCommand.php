<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CreateCollectionCommand extends Command
{
    protected $signature = 'collections:create {name? : The collection key (auto-slugged if omitted)} {--write : Write directly to config/collections.php} {--external : Create an off-repo collection (data files outside git)} {--source-root= : Root directory for external collections (defaults to SIMA_COLLECTIONS_ROOT env or storage/collections)}';

    protected $description = 'Interactively create a chat collection and store it in the collections table and config/collections.php';

    public function handle(): int
    {
        if (! Schema::hasTable('collections')) {
            $this->error('The `collections` table does not exist. Run `php artisan migrate` first.');

            return self::FAILURE;
        }

        $configCollections = array_keys(config('collections', []));

        $isExternal = (bool) $this->option('external');
        $sourceRoot = $this->option('source-root') ?? env('SIMA_COLLECTIONS_ROOT', 'storage/collections');

        $name = $this->resolveName($configCollections);
        if ($name === null) {
            return self::FAILURE;
        }

        $label = $this->ask('Label');
        if (trim((string) $label) === '') {
            $this->error('Label is required.');

            return self::FAILURE;
        }

        $description = trim((string) $this->ask('Description'));

        if ($isExternal) {
            $sourceType = 'files';
            $sourceDir = rtrim($sourceRoot, '/') . '/' . $name;

            // Ensure the external directory exists on disk.
            if (! is_dir($sourceDir)) {
                @mkdir($sourceDir, 0755, true);
                if (! is_dir($sourceDir)) {
                    $this->error("Could not create external directory '{$sourceDir}'.");

                    return self::FAILURE;
                }
            }

            $this->info("External collection root: {$sourceDir}");
            $this->warn("Data files for '{$name}' live outside the repo at {$sourceDir}.");
            $this->warn("Add '{$sourceRoot}' to .gitignore if you haven't already.");
        } else {
            $sourceDir = null;
            $sourceType = $this->choice('Source type', ['table', 'files'], 'table');
            if (! in_array($sourceType, ['table', 'files'], true)) {
                $this->error('Source type must be one of: table, files.');

                return self::FAILURE;
            }
        }

        $sourceTable = null;

        if ($sourceType === 'table') {
            $sourceTable = trim((string) $this->ask('Source table'));

            if ($sourceTable === '') {
                $this->error('Source table is required when source type is `table`.');

                return self::FAILURE;
            }

            if (! Schema::hasTable($sourceTable)) {
                $this->error("Source table '{$sourceTable}' does not exist.");

                return self::FAILURE;
            }
        } else {
            if ($sourceDir === null) {
                $sourceDir = trim((string) $this->ask('Source directory'));

                if ($sourceDir === '') {
                    $this->error('Source directory is required when source type is `files`.');

                    return self::FAILURE;
                }
            }
        }

        $textColumns = $this->parseList((string) $this->ask('Text columns (comma-separated)'));
        if ($textColumns === []) {
            $this->error('At least one text column is required.');

            return self::FAILURE;
        }

        $displayColumns = $this->parseList((string) $this->ask('Display columns (comma-separated)'));

        $labelColumn = trim((string) $this->ask('Label column', 'id'));
        if ($labelColumn === '') {
            $labelColumn = 'id';
        }

        $docType = trim((string) $this->ask('Doc type', 'document'));
        if ($docType === '') {
            $docType = 'document';
        }

        $enabled = $this->confirm('Enabled?', true);

        $record = [
            'label' => $label,
            'description' => $description === '' ? null : $description,
            'source_type' => $sourceType,
            'source_table' => $sourceTable,
            'source_dir' => $sourceDir,
            'text_columns' => json_encode($textColumns),
            'display_columns' => json_encode($displayColumns),
            'label_column' => $labelColumn,
            'doc_type' => $docType,
            'enabled' => (bool) $enabled,
        ];

        if (DB::table('collections')->where('name', $name)->exists()) {
            DB::table('collections')->where('name', $name)->update(
                array_merge($record, ['updated_at' => now()])
            );
            $this->info("Collection '{$name}' updated.");
        } else {
            DB::table('collections')->insert(array_merge($record, [
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
            $this->info("Collection '{$name}' created.");
        }

        $writeToConfig = $this->option('write');

        // External collections skip config write by default (DB-only).
        if (! $writeToConfig && $isExternal) {
            $writeToConfig = $this->confirm('Write to config/collections.php?', false);
        } elseif (! $writeToConfig) {
            $writeToConfig = $this->confirm('Write to config/collections.php?', true);
        }

        if ($writeToConfig) {
            $this->writeToConfig($name, $record, $textColumns, $displayColumns);
        } else {
            $this->printConfigSnippet($name, $record, $textColumns, $displayColumns);
        }

        if ($sourceType === 'files') {
            $this->warn("Don't forget to place your files in {$sourceDir} and run `make index`.");
        }

        return self::SUCCESS;
    }

    protected function resolveName(array $configCollections): ?string
    {
        $name = Str::slug((string) $this->argument('name'));

        if ($name === '') {
            $name = Str::slug((string) $this->ask('Name'));
        }

        if ($name === '') {
            $this->error('Name is required.');

            return null;
        }

        if (! preg_match('/^[a-z0-9_-]+$/', $name)) {
            $this->error('Name must contain only lowercase letters, numbers, dashes, and underscores.');

            return null;
        }

        if (in_array($name, $configCollections, true)) {
            $this->error("Collection '{$name}' already exists in config.");

            return null;
        }

        return $name;
    }

    protected function parseList(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn ($item) => $item !== ''));
    }

    protected function printConfigSnippet(string $name, array $record, array $textColumns, array $displayColumns): void
    {
        $this->line('');
        $this->info('To add this collection to config/collections.php, paste the following into the returned array:');
        $this->line('');
        $this->line("    '{$name}' => [");
        $this->line("        'label' => ".var_export($record['label'], true).',');
        $this->line("        'description' => ".var_export($record['description'], true).',');
        $this->line("        'source_type' => ".var_export($record['source_type'], true).',');
        $this->line("        'source_table' => ".var_export($record['source_table'], true).',');
        $this->line("        'source_dir' => ".var_export($record['source_dir'], true).',');
        $this->line("        'text_columns' => ".var_export($textColumns, true).',');
        $this->line("        'display_columns' => ".var_export($displayColumns, true).',');
        $this->line("        'label_column' => ".var_export($record['label_column'], true).',');
        $this->line("        'doc_type' => ".var_export($record['doc_type'], true).',');
        $this->line("        'enabled' => ".var_export($record['enabled'], true).',');
        $this->line('    ],');
        $this->line('');
    }

    protected function writeToConfig(string $name, array $record, array $textColumns, array $displayColumns): void
    {
        $configPath = config_path('collections.php');

        if (! file_exists($configPath)) {
            $this->error("Config file '{$configPath}' does not exist.");
            $this->printConfigSnippet($name, $record, $textColumns, $displayColumns);
            return;
        }

        $content = file_get_contents($configPath);
        if ($content === false) {
            $this->error("Could not read '{$configPath}'.");
            $this->printConfigSnippet($name, $record, $textColumns, $displayColumns);
            return;
        }

        $entry = $this->buildEntry($name, $record, $textColumns, $displayColumns);

        // Insert before the closing ];
        $newContent = preg_replace('/\n\s*\]\s*;\s*$/', "\n".$entry."\n];", $content);

        if ($newContent === $content) {
            $this->error("Could not find insertion point in '{$configPath}'. Please paste the snippet manually:");
            $this->printConfigSnippet($name, $record, $textColumns, $displayColumns);
            return;
        }

        if (file_put_contents($configPath, $newContent) === false) {
            $this->error("Could not write to '{$configPath}'. Please paste the snippet manually:");
            $this->printConfigSnippet($name, $record, $textColumns, $displayColumns);
            return;
        }

        $this->info("Collection '{$name}' written to config/collections.php.");
    }

    protected function buildEntry(string $name, array $record, array $textColumns, array $displayColumns): string
    {
        $lines = [];
        $lines[] = "    '{$name}' => [";
        $lines[] = "        'label' => ".var_export($record['label'], true).',';
        $lines[] = "        'description' => ".var_export($record['description'], true).',';
        $lines[] = "        'source_type' => ".var_export($record['source_type'], true).',';
        $lines[] = "        'source_table' => ".var_export($record['source_table'], true).',';
        $lines[] = "        'source_dir' => ".var_export($record['source_dir'], true).',';
        $lines[] = "        'text_columns' => ".var_export($textColumns, true).',';
        $lines[] = "        'display_columns' => ".var_export($displayColumns, true).',';
        $lines[] = "        'label_column' => ".var_export($record['label_column'], true).',';
        $lines[] = "        'doc_type' => ".var_export($record['doc_type'], true).',';
        $lines[] = "        'enabled' => ".var_export($record['enabled'], true).',';
        $lines[] = '    ],';

        return implode("\n", $lines)."\n";
}
}
