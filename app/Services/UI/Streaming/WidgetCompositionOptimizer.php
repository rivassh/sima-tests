<?php

namespace App\Services\UI\Streaming;

use App\Services\UI\Schema\UiSchemaFactory;
use App\Services\UI\Rendering\UiRenderer;

/**
 * Widget composition performance optimizer.
 * 
 * Optimizes rendering of deeply nested widget compositions by:
 * - Memoizing rendered output for unchanged schemas
 * - Flattening nested container hierarchies when possible
 * - Caching resolved widget components
 * - Tracking render performance metrics
 */
class WidgetCompositionOptimizer
{
    /** @var array<string, string> Cache of rendered widget output by schema hash */
    private array $renderCache = [];

    /** @var array<string, float> Render performance metrics */
    private array $renderTimes = [];

    /** @var UiRenderer */
    private UiRenderer $renderer;

    /** @var int Maximum cache entries */
    private int $maxCacheSize;

    /** @var bool Enable caching */
    private bool $enableCache;

    /** @var array<string, mixed> Merged configuration */
    private array $config;

    public function __construct(UiRenderer $renderer, array $config = [])
    {
        $this->renderer = $renderer;
        $this->config = array_merge([
            'enable_cache' => true,
            'max_cache_size' => 500,
        ], $config);

        $this->maxCacheSize = (int) $this->config['max_cache_size'];
        $this->enableCache = (bool) $this->config['enable_cache'];
    }

    /**
     * Render a widget schema with optimization.
     *
     * @param array $schema Widget schema
     * @param array $data Source data
     * @return string Rendered HTML
     */
    public function renderOptimized(array $schema, array $data = []): string
    {
        $startTime = microtime(true);

        $schemaHash = $this->computeSchemaHash($schema, $data);

        // Check cache
        if ($this->enableCache && isset($this->renderCache[$schemaHash])) {
            $this->recordRenderTime($schemaHash, microtime(true) - $startTime, true);
            return $this->renderCache[$schemaHash];
        }

        // Render via renderer
        $output = $this->renderer->render($schema, $data);

        // Cache result
        if ($this->enableCache) {
            if (count($this->renderCache) >= $this->maxCacheSize) {
                // Remove oldest entry
                $firstKey = array_key_first($this->renderCache);
                unset($this->renderCache[$firstKey]);
            }
            $this->renderCache[$schemaHash] = $output;
        }

        $this->recordRenderTime($schemaHash, microtime(true) - $startTime, false);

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
        $this->renderTimes = [];
    }

    /**
     * Get cache statistics.
     *
     * @return array Cache hit rate and entry count
     */
    public function getCacheStats(): array
    {
        $hits = array_sum(array_column($this->renderTimes, 'cache_hit'));
        $total = count($this->renderTimes);

        return [
            'entries' => count($this->renderCache),
            'max_entries' => $this->maxCacheSize,
            'total_renders' => $total,
            'cache_hits' => $hits,
            'cache_misses' => $total - $hits,
            'hit_rate' => $total > 0 ? round(($hits / $total) * 100, 2) : 0,
        ];
    }

    /**
     * Get average render time in ms.
     *
     * @return float
     */
    public function getAverageRenderTime(): float
    {
        if (empty($this->renderTimes)) {
            return 0;
        }

        $total = array_sum(array_column($this->renderTimes, 'time'));
        return round(($total / count($this->renderTimes)) * 1000, 3);
    }

    /**
     * Flatten nested container schemas to reduce render overhead.
     *
     * @param array $schema Widget schema
     * @return array Flattened schema
     */
    public function flattenSchema(array $schema): array
    {
        if (!isset($schema['type']) || $schema['type'] !== 'container') {
            return $schema;
        }

        $children = $schema['children'] ?? [];
        $flattenedChildren = [];

        foreach ($children as $child) {
            // Recursively flatten children first
            $flattenedChildren[] = $this->flattenSchema($child);
        }

        $schema['children'] = $flattenedChildren;

        // If this container has only one child that is also a container,
        // we can flatten them together
        if (count($flattenedChildren) === 1 && isset($flattenedChildren[0]['type']) && $flattenedChildren[0]['type'] === 'container') {
            $inner = $flattenedChildren[0];
            $schema['children'] = $inner['children'] ?? [];
            // Merge inner props into outer
            if (isset($inner['props'])) {
                foreach ($inner['props'] as $key => $value) {
                    if (!isset($schema['props'][$key])) {
                        $schema['props'][$key] = $value;
                    }
                }
            }
        }

        return $schema;
    }

    /**
     * Compute a hash for the schema + data combination.
     *
     * @param array $schema Widget schema
     * @param array $data Source data
     * @return string Hash
     */
    private function computeSchemaHash(array $schema, array $data): string
    {
        return hash('xxh128', serialize([
            'schema' => $schema,
            'data' => $data,
        ]));
    }

    /**
     * Record render time metrics.
     *
     * @param string $schemaHash Schema hash
     * @param float $time Render time in seconds
     * @param bool $cacheHit Whether result came from cache
     * @return void
     */
    private function recordRenderTime(string $schemaHash, float $time, bool $cacheHit): void
    {
        // Keep only last 1000 entries
        if (count($this->renderTimes) >= 1000) {
            array_shift($this->renderTimes);
        }

        $this->renderTimes[] = [
            'schema_hash' => $schemaHash,
            'time' => $time,
            'cache_hit' => $cacheHit,
            'timestamp' => microtime(true),
        ];
    }

    /**
     * Get all performance metrics.
     *
     * @return array Performance metrics
     */
    public function getMetrics(): array
    {
        return [
            'cache' => $this->getCacheStats(),
            'average_render_time_ms' => $this->getAverageRenderTime(),
        ];
    }
}