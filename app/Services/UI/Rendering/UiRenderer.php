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
    /** @var array<string, array{output: string, created_at: int, expires_at: int}> */
    private array $renderCache = [];
    private int $maxCacheSize = 100;
    private int $cacheTtlSeconds = 300;
    private int $cacheHits = 0;
    private int $cacheMisses = 0;

    /**
     * Constructor with optional dependencies for testing.
     *
     * @param UiSchemaValidator|null $validator Validator instance
     * @param ComponentResolver|null $resolver Component resolver instance
     * @param PropMapper|null $propMapper Prop mapper instance
     * @param WidgetCompositionOptimizer|null $optimizer Composition optimizer
     * @param int $maxCacheSize Maximum render cache entries (0 disables caching)
     * @param int $cacheTtlSeconds Render cache TTL in seconds (0 = expire immediately)
     */
    public function __construct(
        ?UiSchemaValidator $validator = null,
        ?ComponentResolver $resolver = null,
        ?PropMapper $propMapper = null,
        ?WidgetCompositionOptimizer $optimizer = null,
        int $maxCacheSize = 100,
        int $cacheTtlSeconds = 300
    ) {
        $this->validator = $validator ?? new UiSchemaValidator();
        $this->resolver = $resolver ?? new ComponentResolver();
        $this->propMapper = $propMapper ?? new PropMapper();
        // Default optimizer wraps THIS instance. (Previously `new self()`
        // here, which recursed forever: each inner renderer built another
        // optimizer with another renderer until OOM.)
        $this->optimizer = $optimizer ?? new WidgetCompositionOptimizer($this);
        $this->maxCacheSize = max(0, $maxCacheSize);
        $this->cacheTtlSeconds = max(0, $cacheTtlSeconds);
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

        // Check cache (expired entries count as misses and are dropped)
        $now = time();
        $cached = $this->renderCache[$cacheKey] ?? null;
        if ($cached !== null && $now < $cached['expires_at']) {
            $this->cacheHits++;

            return $cached['output'];
        }
        if ($cached !== null) {
            unset($this->renderCache[$cacheKey]);
        }
        $this->cacheMisses++;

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

        // Cache result (FIFO eviction beyond max size)
        $this->storeInCache($cacheKey, $output);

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
        // Deep-normalize COPIES: associative keys sorted recursively,
        // list order preserved. The caller's arrays (and nested arrays)
        // are never sorted/mutated in place, and equal schemas hash
        // identically regardless of key order at any depth.
        return hash('xxh128', serialize([
            'schema' => $this->normalizeForCacheKey($schema),
            'data' => $this->normalizeForCacheKey($data),
        ]));
    }

    /**
     * Return a copy of $value with associative-array keys sorted
     * recursively. Sequential lists keep their order (element order is
     * semantically meaningful); $value itself is not modified.
     *
     * @param  array<string|int, mixed>  $value
     * @return array<string|int, mixed>
     */
    private function normalizeForCacheKey(array $value): array
    {
        if (array_is_list($value)) {
            return array_map(
                fn ($item) => is_array($item) ? $this->normalizeForCacheKey($item) : $item,
                $value
            );
        }

        $copy = $value;
        ksort($copy);

        foreach ($copy as $key => $item) {
            if (is_array($item)) {
                $copy[$key] = $this->normalizeForCacheKey($item);
            }
        }

        return $copy;
    }

    /**
     * Store rendered output with creation/expiry timestamps, evicting
     * oldest entries (FIFO) when the cache is full. Hits do not refresh
     * an entry's position; re-storing an expired/refreshed entry moves
     * it to the newest position. Expired entries are purged first.
     */
    private function storeInCache(string $cacheKey, string $output): void
    {
        if ($this->maxCacheSize === 0) {
            return;
        }

        $now = time();
        $this->purgeExpiredEntries($now);

        unset($this->renderCache[$cacheKey]);

        while (count($this->renderCache) >= $this->maxCacheSize) {
            $firstKey = array_key_first($this->renderCache);
            if ($firstKey === null) {
                break;
            }
            unset($this->renderCache[$firstKey]);
        }

        $this->renderCache[$cacheKey] = [
            'output' => $output,
            'created_at' => $now,
            'expires_at' => $now + $this->cacheTtlSeconds,
        ];
    }

    /**
     * Remove every entry whose TTL has elapsed.
     */
    private function purgeExpiredEntries(int $now): void
    {
        foreach ($this->renderCache as $key => $entry) {
            if ($now >= $entry['expires_at']) {
                unset($this->renderCache[$key]);
            }
        }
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
     * Clear the render cache and reset hit/miss counters.
     *
     * @return void
     */
    public function clearCache(): void
    {
        $this->renderCache = [];
        $this->cacheHits = 0;
        $this->cacheMisses = 0;
    }

    /**
     * Set the maximum number of cached renders (0 disables caching).
     * Shrinking the limit evicts oldest (FIFO) entries immediately.
     */
    public function setMaxCacheSize(int $maxCacheSize): void
    {
        $this->maxCacheSize = max(0, $maxCacheSize);

        if ($this->maxCacheSize === 0) {
            $this->renderCache = [];

            return;
        }

        while (count($this->renderCache) > $this->maxCacheSize) {
            $firstKey = array_key_first($this->renderCache);
            if ($firstKey === null) {
                break;
            }
            unset($this->renderCache[$firstKey]);
        }
    }

    /**
     * Set the render cache TTL in seconds (0 = entries expire immediately).
     * Existing entries keep the expiry they were stored with.
     */
    public function setCacheTtlSeconds(int $cacheTtlSeconds): void
    {
        $this->cacheTtlSeconds = max(0, $cacheTtlSeconds);
    }

    /**
     * Get cache statistics, including hit/miss counters and the hit
     * rate as a percentage (0–100, 2 decimal places; 0 with no lookups).
     * Expired entries are purged before sizing.
     *
     * @return array{cache_size: int, max_cache_size: int, cache_ttl_seconds: int, hits: int, misses: int, total_lookups: int, hit_rate: float, hit_rate_percent: float}
     */
    public function getCacheStats(): array
    {
        $this->purgeExpiredEntries(time());

        $totalLookups = $this->cacheHits + $this->cacheMisses;
        $hitRatePercent = $totalLookups > 0
            ? round(($this->cacheHits / $totalLookups) * 100, 2)
            : 0.0;

        return [
            'cache_size' => count($this->renderCache),
            'max_cache_size' => $this->maxCacheSize,
            'cache_ttl_seconds' => $this->cacheTtlSeconds,
            'hits' => $this->cacheHits,
            'misses' => $this->cacheMisses,
            'total_lookups' => $totalLookups,
            'hit_rate' => $hitRatePercent,
            'hit_rate_percent' => $hitRatePercent,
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
