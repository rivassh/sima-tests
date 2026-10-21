<?php

declare(strict_types=1);

namespace App\Modules\Chat\Rag;

use App\Modules\Chat\Contracts\CollectionRegistryInterface;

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

    public function register(string $name, array $config): void
    {
        static::$config[$name] = array_merge(
            static::$config[$name] ?? [],
            $config
        );
    }

    public function get(string $name): ?array
    {
        if (! isset(static::$config[$name])) {
            return null;
        }

        // Apply DB overrides (runtime configuration).
        return $this->withOverrides(static::$config[$name]);
    }

    public function all(): array
    {
        return $this->withOverrides(static::$config);
    }

    public function names(): array
    {
        return array_keys(static::$config);
    }

    public function has(string $name): bool
    {
        return isset(static::$config[$name]);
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
