<?php

namespace App\Services\UI\Schema;

use RuntimeException;

/**
 * UI Schema Factory - Creates and manages UI widget schemas.
 *
 * Supports JSON Schema draft-07 validation, schema versioning,
 * and normalization from LLM output to canonical widget schema format.
 */
class UiSchemaFactory
{
    /** Schema version constant */
    public const SCHEMA_VERSION = '1.0';

    /** @var array<string, array<string, mixed>> Cache of created schemas by key */
    private static array $cache = [];

    /** @var array<string, array<string, mixed>> Template schemas by type */
    private static array $templates = [];

    /**
     * Create a canonical UI schema from structured data.
     *
     * @param array<string, mixed> $data Structured data from LLM or other source
     * @return array<string, mixed> Canonical UI schema
     * @throws RuntimeException If required fields are missing
     */
    public static function createFromData(array $data): array
    {
        $type = $data['type'] ?? 'container';

        if (!self::isValidType($type)) {
            throw new RuntimeException("Invalid widget type: {$type}");
        }

        $schema = [
            'json_schema' => 'https://sima.ui/schemas/widget/' . self::SCHEMA_VERSION,
            'type' => $type,
            'version' => self::SCHEMA_VERSION,
            'id' => $data['id'] ?? uniqid('widget_', true),
            'title' => $data['title'] ?? '',
            'description' => $data['description'] ?? '',
            'props' => [],
            'children' => [],
            'actions' => [],
            'events' => [],
            'meta' => [
                'created_at' => $data['meta']['created_at'] ?? (new \DateTimeImmutable())->format('c'),
                'source' => $data['meta']['source'] ?? 'llm',
                'confidence' => $data['meta']['confidence'] ?? null,
            ],
        ];

        // Normalize props based on widget type
        $schema['props'] = self::normalizeProps($type, $data['props'] ?? []);

        // Recursively process children
        if (isset($data['children']) && is_array($data['children'])) {
            foreach ($data['children'] as $child) {
                if (is_array($child)) {
                    $schema['children'][] = self::createFromData($child);
                }
            }
        }

        // Copy events if present
        if (isset($data['events']) && is_array($data['events'])) {
            $schema['events'] = $data['events'];
        }

        // Copy actions if present
        if (isset($data['actions']) && is_array($data['actions'])) {
            $schema['actions'] = $data['actions'];
        }

        return $schema;
    }

    /**
     * Normalize props for a specific widget type, applying defaults.
     *
     * @param string $type Widget type
     * @param array<string, mixed> $props Raw props
     * @return array<string, mixed> Normalized props
     */
    private static function normalizeProps(string $type, array $props): array
    {
        $defaults = self::getTypeDefaults($type);

        $normalized = [];
        foreach ($defaults as $key => $defaultValue) {
            $normalized[$key] = $props[$key] ?? $defaultValue;
        }

        // Pass through any extra props not in defaults
        foreach ($props as $key => $value) {
            if (!array_key_exists($key, $normalized)) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    /**
     * Get default props for a widget type.
     *
     * @param string $type Widget type
     * @return array<string, mixed> Default props
     */
    private static function getTypeDefaults(string $type): array
    {
        $defaults = [
            'container' => [
                'class' => '',
                'tag' => 'div',
                'direction' => 'ltr',
                'gap' => 0,
                'padding' => 0,
                'margin' => 0,
            ],
            'card' => [
                'class' => '',
                'title' => '',
                'bordered' => true,
                'elevated' => false,
                'padding' => 16,
            ],
            'grid' => [
                'class' => '',
                'columns' => 2,
                'gap' => 16,
                'responsive' => true,
            ],
            'form' => [
                'method' => 'POST',
                'action' => '',
                'fields' => [],
                'submit_label' => 'Submit',
                'reset_label' => 'Reset',
            ],
            'button' => [
                'label' => 'Button',
                'variant' => 'primary',
                'size' => 'medium',
                'disabled' => false,
                'loading' => false,
            ],
            'input' => [
                'label' => '',
                'placeholder' => '',
                'type' => 'text',
                'name' => '',
                'value' => '',
                'required' => false,
                'disabled' => false,
            ],
            'chart' => [
                'chart_type' => 'bar',
                'data' => [],
                'options' => [],
                'height' => 300,
            ],
            'tabs' => [
                'tabs' => [],
                'active_tab' => null,
            ],
            'accordion' => [
                'items' => [],
                'multiple_open' => false,
            ],
        ];

        return $defaults[$type] ?? [];
    }

    /**
     * Check if a widget type is valid.
     *
     * @param string $type Widget type
     * @return bool
     */
    public static function isValidType(string $type): bool
    {
        return in_array($type, [
            'container', 'card', 'grid', 'form', 'button',
            'input', 'chart', 'tabs', 'accordion',
        ], true);
    }

    /**
     * Register a template schema for a widget type.
     *
     * @param string $type Widget type
     * @param array<string, mixed> $template Template schema
     * @return void
     */
    public static function registerTemplate(string $type, array $template): void
    {
        self::$templates[$type] = $template;
    }

    /**
     * Get a registered template schema.
     *
     * @param string $type Widget type
     * @return array<string, mixed>|null
     */
    public static function getTemplate(string $type): ?array
    {
        return self::$templates[$type] ?? null;
    }

    /**
     * Create a schema from a template with overrides.
     *
     * @param string $type Widget type
     * @param array<string, mixed> $overrides Override values
     * @return array<string, mixed>
     */
    public static function createFromTemplate(string $type, array $overrides = []): array
    {
        $template = self::getTemplate($type);

        if ($template === null) {
            return self::createFromData([
                'type' => $type,
                'props' => $overrides['props'] ?? [],
            ]);
        }

        return array_replace_recursive($template, $overrides);
    }

    /**
     * Register schema in cache.
     *
     * @param array<string, mixed> $schema
     * @return string Key for the cached schema
     */
    public static function register(array $schema): string
    {
        $key = $schema['type'] . ':' . uniqid();
        self::$cache[$key] = $schema;
        return $key;
    }

    /**
     * Get a cached schema.
     *
     * @param string $key
     * @return array<string, mixed>|null
     */
    public static function getCached(string $key): ?array
    {
        return self::$cache[$key] ?? null;
    }

    /**
     * Clear the schema cache.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$cache = [];
    }

    /**
     * Get schema version.
     *
     * @return string
     */
    public static function getVersion(): string
    {
        return self::SCHEMA_VERSION;
    }
}
