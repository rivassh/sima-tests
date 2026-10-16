<?php

namespace App\Services\UI\Rendering;

use App\Services\UI\Contracts\WidgetInterface;
use App\Services\UI\Schema\UiSchemaFactory;
use App\Services\UI\Validators\UiSchemaValidator;
use App\Services\UI\Streaming\WidgetCompositionOptimizer;

/**
 * UI Renderer - Renders UI widget schemas to HTML with caching and optimization.
 *
 * Features render lifecycle hooks (beforeRender, afterRender), schema caching,
 * composition optimization, and comprehensive error handling.
 */
class UiRenderer
{
    private UiSchemaValidator $validator;
    private ComponentResolver $resolver;
    private PropMapper $propMapper;
    private WidgetCompositionOptimizer $optimizer;
    private array $renderCache = [];
    private int $maxCacheSize = 100;

    /**
     * Constructor with optional dependencies for testing.
     *
     * @param UiSchemaValidator|null $validator Validator instance
     * @param ComponentResolver|null $resolver Component resolver instance
     * @param PropMapper|null $propMapper Prop mapper instance
     * @param WidgetCompositionOptimizer|null $optimizer Composition optimizer
     */
    public function __construct(
        UiSchemaValidator $validator = null,
        ComponentResolver $resolver = null,
        PropMapper $propMapper = null,
        WidgetCompositionOptimizer $optimizer = null
    ) {
        $this->validator = $validator ?? new UiSchemaValidator();
        $this->resolver = $resolver ?? new ComponentResolver();
        $this->propMapper = $propMapper ?? new PropMapper();
        $this->optimizer = $optimizer ?? new WidgetCompositionOptimizer(new self());
    }

    /**
     * Render a UI schema to HTML.
     *
     * @param array<string, mixed> $schema UI schema
     * @param array<string, mixed> $data Source data
     * @param array<string, mixed> $options Render options
     * @return string Rendered HTML
     * @throws \RuntimeException If schema is invalid or widget not found
     */
    public function render(array $schema, array $data = [], array $options = []): string
    {
        $this->validator->validate($schema);

        // Generate cache key
        $cacheKey = $this->generateCacheKey($schema, $data);

        // Check cache
        if (isset($this->renderCache[$cacheKey])) {
            return $this->renderCache[$cacheKey];
        }

        // Optimize schema composition
        $optimizedSchema = $this->optimizer->flattenSchema($schema);

        // Apply before-render hooks
        $optimizedSchema = $this->applyBeforeRenderHooks($optimizedSchema, $data);

        // Resolve widget
        $widget = $this->resolver->resolve($optimizedSchema['type']);
        if ($widget === null) {
            throw new \RuntimeException("Widget not found for type: {$optimizedSchema['type']}");
        }

        // Map props
        $props = $this->propMapper->map($optimizedSchema, $data);

        // Apply after-render hooks to props
        $props = $this->applyAfterRenderHooks($props, $optimizedSchema, $data);

        // Render widget
        $output = $widget->render($props);

        // Apply output post-processing
        $output = $this->postProcessOutput($output, $optimizedSchema);

        // Cache result (with size limit)
        if (count($this->renderCache) >= $this->maxCacheSize) {
            // Remove oldest entry (simple FIFO)
            $firstKey = array_key_first($this->renderCache);
            unset($this->renderCache[$firstKey]);
        }
        $this->renderCache[$cacheKey] = $output;

        return $output;
    }

    /**
     * Render a list of schemas.
     *
     * @param array<string, mixed> $schemas Array of UI schemas
     * @param array<string, mixed> $data Source data
     * @return string Concatenated HTML output
     */
    public function renderMany(array $schemas, array $data = []): string
    {
        $output = '';
        foreach ($schemas as $schema) {
            $output .= $this->render($schema, $data);
        }
        return $output;
    }

    /**
     * Generate a cache key for schema + data combination.
     *
     * @param array<string, mixed> $schema UI schema
     * @param array<string, mixed> $data Source data
     * @return string Cache key
     */
    private function generateCacheKey(array $schema, array $data): string
    {
        // Sort arrays for consistent hashing
        ksort($schema);
        ksort($data);

        return hash('xxh128', serialize([
            'schema' => $schema,
            'data' => $data,
        ]));
    }

    /**
     * Apply before-render hooks to schema.
     *
     * @param array<string, mixed> $schema UI schema
     * @param array<string, mixed> $data Source data
     * @return array<string, mixed> Modified schema
     */
    private function applyBeforeRenderHooks(array $schema, array $data): array
    {
        // Hook: Normalize schema values
        $schema = $this->normalizeSchemaValues($schema);

        // Hook: Apply data defaults to props
        if (isset($schema['props']) && is_array($data)) {
            foreach ($data as $key => $value) {
                if (array_key_exists($key, $schema['props']) && $schema['props'][$key] === '') {
                    $schema['props'][$key] = $value;
                }
            }
        }

        return $schema;
    }

    /**
     * Apply after-render hooks to props.
     *
     * @param array<string, mixed> $props Rendered props
     * @param array<string, mixed> $schema UI schema
     * @param array<string, mixed> $data Source data
     * @return array<string, mixed> Modified props
     */
    private function applyAfterRenderHooks(array $props, array $schema, array $data): array
    {
        // Hook: Ensure required classes are present
        if (isset($props['props']['class'])) {
            $class = $props['props']['class'];
            $baseClass = match ($schema['type']) {
                'container' => 'ui-container',
                'card' => 'ui-card',
                'grid' => 'ui-grid',
                'form' => 'ui-form',
                default => 'ui-widget',
            };
            if (!str_contains($class, $baseClass)) {
                $props['props']['class'] = trim($baseClass . ' ' . $class);
            }
        }

        return $props;
    }

    /**
     * Normalize schema values (ensure consistent types, defaults).
     *
     * @param array<string, mixed> $schema UI schema
     * @return array<string, mixed> Normalized schema
     */
    private function normalizeSchemaValues(array $schema): array
    {
        // Ensure children is always an array
        if (!isset($schema['children']) || !is_array($schema['children'])) {
            $schema['children'] = [];
        }

        // Ensure events and actions are arrays
        foreach (['events', 'actions'] as $field) {
            if (!isset($schema[$field]) || !is_array($schema[$field])) {
                $schema[$field] = [];
            }
        }

        return $schema;
    }

    /**
     * Post-process rendered output (minify, add data attributes, etc).
     *
     * @param string $output Rendered HTML
     * @param array<string, mixed> $schema UI schema
     * @return string Processed output
     */
    private function postProcessOutput(string $output, array $schema): string
    {
        // Add widget type as data attribute for debugging/dev
        if (isset($schema['id'])) {
            $output = str_replace(
                '<' . ($schema['props']['tag'] ?? 'div'),
                '<' . ($schema['props']['tag'] ?? 'div') . ' data-widget-type="' . $schema['type'] . '" data-widget-id="' . htmlspecialchars($schema['id'], ENT_QUOTES) . '"',
                $output
            );
        }

        return $output;
    }

    /**
     * Clear the render cache.
     *
     * @return void
     */
    public function clearCache(): void
    {
        $this->renderCache = [];
    }

    /**
     * Get cache statistics.
     *
     * @return array Cache hit/miss stats
     */
    public function getCacheStats(): array
    {
        // This would be enhanced with actual hit/miss tracking
        return [
            'cache_size' => count($this->renderCache),
            'max_cache_size' => $this->maxCacheSize,
        ];
    }

    /**
     * Get the validator instance.
     *
     * @return UiSchemaValidator
     */
    public function getValidator(): UiSchemaValidator
    {
        return $this->validator;
    }
}
