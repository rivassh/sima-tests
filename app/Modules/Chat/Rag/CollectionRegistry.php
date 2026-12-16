<?php

declare(strict_types=1);

namespace App\Modules\Chat\Rag;

use App\Modules\Chat\Contracts\CollectionRegistryInterface;
use Illuminate\Support\Facades\DB;

/**
 * Config-driven collection registry with DB-override capability.
 *
 * Each collection declares: label, source_type (`table` | `files`), the
 * source table or files directory, searchable/display columns, label column,
 * doc_type, and whether it is enabled. The hardcoded `$collectionSources`
 * map in DatabaseRetrieval is replaced by this registry so new collections
 * (org-docs, hr-policies, engineering standards, ...) can be added at runtime
 * without code changes.
 */
class CollectionRegistry implements CollectionRegistryInterface
{
    /**
     * @var array<string, array<string, mixed>>
     */
    protected static array $config = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    protected static array $dbOverrides = [];

    /**
     * Build the registry from config().
     */
    public static function configure(array $config): void
    {
        static::$config = $config;
    }

    /**
     * Load runtime overrides from the `collections` DB table.
     *
     * Idempotent: clears prior overrides so repeated calls (e.g. per-request in
     * PHP-FPM workers) don't accumulate stale entries.
     */
    public static function loadDbOverrides(): void
    {
        static::$dbOverrides = [];

        try {
            $rows = DB::table('collections')->where('enabled', true)->get();
            foreach ($rows as $row) {
                $overrides = [
                    'label' => $row->label,
                    'description' => $row->description,
                    'source_type' => $row->source_type,
                    'source_table' => $row->source_table,
                    'source_dir' => $row->source_dir ?? null,
                    'text_columns' => $row->text_columns ? json_decode($row->text_columns, true) : null,
                    'display_columns' => $row->display_columns ? json_decode($row->display_columns, true) : null,
                    'label_column' => $row->label_column,
                    'doc_type' => $row->doc_type,
                    'enabled' => (bool) $row->enabled,
                ];

                // Only keep non-null values to merge over config
                static::$dbOverrides[$row->name] = array_filter($overrides, fn ($v) => $v !== null);
            }
        } catch (\Throwable $e) {
            // Table may not exist (e.g. first deploy before migrations) — silent no-op
        }
    }

    public function register(string $name, array $config): void
    {
        static::$config[$name] = array_merge(
            static::$config[$name] ?? [],
            $config
        );
    }

    public function get(string $name): ?array
    {
        // Config-backed collection with optional DB overrides.
        if (isset(static::$config[$name])) {
            return $this->withOverrides(static::$config[$name]);
        }

        // DB-only collection (registered at runtime, not in config).
        if (isset(static::$dbOverrides[$name])) {
            return static::$dbOverrides[$name];
        }

        return null;
    }

    public function all(): array
    {
        $result = $this->withOverrides(static::$config);

        // Include DB-only collections not present in config.
        foreach (static::$dbOverrides as $name => $overrides) {
            if (! isset($result[$name])) {
                $result[$name] = $overrides;
            }
        }

        return $result;
    }

    public function names(): array
    {
        return array_merge(array_keys(static::$config), array_keys(static::$dbOverrides));
    }

    public function has(string $name): bool
    {
        return isset(static::$config[$name]) || isset(static::$dbOverrides[$name]);
    }

    /**
     * Merge runtime DB rows over the static config.
     *
     * @return array<string, array<string, mixed>>
     */
    private function withOverrides(array $config): array
    {
        foreach (static::$dbOverrides as $name => $overrides) {
            if (! isset($config[$name])) {
                continue;
            }

            $config[$name] = array_merge($config[$name], $overrides);
        }

        return $config;
    }
}
