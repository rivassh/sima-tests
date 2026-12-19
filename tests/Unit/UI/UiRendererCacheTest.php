<?php

declare(strict_types=1);

namespace Tests\Unit\UI;

use App\Services\UI\Rendering\ComponentResolver;
use App\Services\UI\Rendering\PropMapper;
use App\Services\UI\Rendering\UiRenderer;
use App\Services\UI\Streaming\WidgetCompositionOptimizer;
use App\Services\UI\Validators\UiSchemaValidator;
use App\Services\UI\Widgets\BaseWidget;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * task-wbs-043: UiRenderer cache predictability.
 *
 * Covers deterministic cache keys (deep key-order normalization without
 * mutating caller arrays), TTL expiration with stored timestamps,
 * hit/miss tracking with hit-rate percentage, and FIFO eviction
 * (hits do not refresh position). Also guards the constructor-recursion
 * regression: the default optimizer must wrap the renderer being
 * constructed, not a fresh `new self()` (previously infinite recursion/OOM).
 */
class UiRendererCacheTest extends TestCase
{
    private object $widget;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function countingWidget(): BaseWidget
    {
        $widget = new class extends BaseWidget
        {
            public int $calls = 0;

            public function __construct()
            {
                parent::__construct('counting');
            }

            public function render(array $props): string
            {
                $this->calls++;

                return '<div>call-'.$this->calls.'</div>';
            }
        };
        $this->widget = $widget;

        return $widget;
    }

    private function makeRenderer(int $maxCacheSize = 100, int $cacheTtlSeconds = 300): UiRenderer
    {
        $widget = $this->countingWidget();

        $validator = Mockery::mock(UiSchemaValidator::class);
        $validator->shouldReceive('validate')->byDefault()->andReturn(true);

        $resolver = Mockery::mock(ComponentResolver::class);
        $resolver->shouldReceive('resolve')->byDefault()->andReturn($widget);

        $propMapper = Mockery::mock(PropMapper::class);
        $propMapper->shouldReceive('map')->byDefault()
            ->andReturnUsing(fn (array $schema): array => ['props' => $schema['props'] ?? []]);

        $optimizer = Mockery::mock(WidgetCompositionOptimizer::class);
        $optimizer->shouldReceive('flattenSchema')->byDefault()
            ->andReturnUsing(fn (array $schema): array => $schema);

        return new UiRenderer($validator, $resolver, $propMapper, $optimizer, $maxCacheSize, $cacheTtlSeconds);
    }

    private function schema(string $class = 'x'): array
    {
        return [
            'type' => 'container',
            'props' => ['class' => $class, 'tag' => 'div'],
            'children' => [],
        ];
    }

    public function test_default_constructor_renders_without_recursion(): void
    {
        // Regression: `new WidgetCompositionOptimizer(new self())` recursed
        // until OOM, so a default-constructed renderer could never render.
        $renderer = new UiRenderer();

        $first = $renderer->render($this->schema(), ['a' => 1]);
        $second = $renderer->render($this->schema(), ['a' => 1]);

        $this->assertSame($first, $second);
        $stats = $renderer->getCacheStats();
        $this->assertSame(1, $stats['hits']);
        $this->assertSame(1, $stats['misses']);
    }

    public function test_cache_key_is_deterministic_across_key_order_at_any_depth(): void
    {
        $renderer = $this->makeRenderer();

        $schemaA = [
            'type' => 'container',
            'props' => ['class' => 'x', 'tag' => 'div', 'meta' => ['b' => 2, 'a' => 1]],
            'children' => [],
        ];
        $schemaB = [
            'children' => [],
            'props' => ['meta' => ['a' => 1, 'b' => 2], 'tag' => 'div', 'class' => 'x'],
            'type' => 'container',
        ];
        $dataA = ['user' => ['name' => 'n', 'id' => 7], 'flag' => true];
        $dataB = ['flag' => true, 'user' => ['id' => 7, 'name' => 'n']];

        $renderer->render($schemaA, $dataA);
        $renderer->render($schemaB, $dataB);

        $this->assertSame(1, $this->widget->calls, 'reordered keys must hit the same cache entry');
        $this->assertSame(1, $renderer->getCacheStats()['hits']);
    }

    public function test_cache_key_generation_does_not_mutate_caller_arrays(): void
    {
        $renderer = $this->makeRenderer();

        $schema = [
            'props' => ['tag' => 'div', 'class' => 'x'],
            'type' => 'container',
            'children' => [],
        ];
        $data = ['z' => ['b' => 2, 'a' => 1], 'a' => 1];
        $schemaBefore = $schema;
        $dataBefore = $data;

        $renderer->render($schema, $data);

        $this->assertSame($schemaBefore, $schema);
        $this->assertSame($dataBefore, $data);
    }

    public function test_list_order_still_produces_distinct_cache_keys(): void
    {
        $renderer = $this->makeRenderer();

        $renderer->render($this->schema(), ['ids' => [1, 2]]);
        $renderer->render($this->schema(), ['ids' => [2, 1]]);

        $this->assertSame(2, $this->widget->calls);
        $this->assertSame(2, $renderer->getCacheStats()['misses']);
        $this->assertSame(0, $renderer->getCacheStats()['hits']);
    }

    public function test_entries_carry_timestamps_and_expire_after_ttl(): void
    {
        $renderer = $this->makeRenderer(100, 3600);
        $renderer->render($this->schema());

        $prop = new ReflectionProperty(UiRenderer::class, 'renderCache');
        $entries = $prop->getValue($renderer);

        $this->assertCount(1, $entries);
        $entry = array_values($entries)[0];
        $this->assertArrayHasKey('created_at', $entry);
        $this->assertArrayHasKey('expires_at', $entry);
        $this->assertSame(3600, $entry['expires_at'] - $entry['created_at']);
    }

    public function test_zero_ttl_expires_immediately(): void
    {
        $renderer = $this->makeRenderer(100, 0);

        $renderer->render($this->schema());
        $renderer->render($this->schema());

        $this->assertSame(2, $this->widget->calls, 'TTL=0 entries must never hit');
        $stats = $renderer->getCacheStats();
        $this->assertSame(0, $stats['hits']);
        $this->assertSame(2, $stats['misses']);
        $this->assertSame(0, $stats['cache_size'], 'expired entries are purged from stats');
    }

    public function test_hit_miss_tracking_and_hit_rate_percentage(): void
    {
        $renderer = $this->makeRenderer();

        $renderer->render($this->schema('a')); // miss
        $renderer->render($this->schema('a')); // hit
        $renderer->render($this->schema('b')); // miss
        $renderer->render($this->schema('b')); // hit
        $renderer->render($this->schema('b')); // hit

        $stats = $renderer->getCacheStats();
        $this->assertSame(3, $stats['hits']);
        $this->assertSame(2, $stats['misses']);
        $this->assertSame(5, $stats['total_lookups']);
        $this->assertSame(60.0, $stats['hit_rate_percent']);
        $this->assertSame(60.0, $stats['hit_rate']);
        $this->assertSame(2, $stats['cache_size']);
    }

    public function test_fresh_renderer_reports_zero_stats(): void
    {
        $stats = $this->makeRenderer()->getCacheStats();

        $this->assertSame(0, $stats['hits']);
        $this->assertSame(0, $stats['misses']);
        $this->assertSame(0, $stats['total_lookups']);
        $this->assertSame(0.0, $stats['hit_rate_percent']);
        $this->assertSame(0, $stats['cache_size']);
    }

    public function test_fifo_eviction_oldest_first_and_hits_do_not_refresh_position(): void
    {
        $renderer = $this->makeRenderer(2, 300);

        $renderer->render($this->schema('a')); // miss -> [a]
        $renderer->render($this->schema('b')); // miss -> [a,b]
        $renderer->render($this->schema('a')); // hit  -> order unchanged [a,b]
        $renderer->render($this->schema('c')); // miss -> evicts a (oldest) [b,c]

        $renderer->render($this->schema('b')); // hit (still cached)
        $renderer->render($this->schema('a')); // miss (was evicted)

        $this->assertSame(4, $this->widget->calls);
        $stats = $renderer->getCacheStats();
        $this->assertSame(2, $stats['cache_size']);
        $this->assertSame(2, $stats['hits']);
        $this->assertSame(4, $stats['misses']);
    }

    public function test_shrinking_max_size_evicts_oldest_entries_first(): void
    {
        $renderer = $this->makeRenderer(100, 300);

        $renderer->render($this->schema('a'));
        $renderer->render($this->schema('b'));
        $renderer->render($this->schema('c')); // [a,b,c]

        $renderer->setMaxCacheSize(1);

        $this->assertSame(1, $renderer->getCacheStats()['cache_size']);
        $renderer->render($this->schema('c')); // hit (newest survives)
        $renderer->render($this->schema('a')); // miss (evicted)

        $stats = $renderer->getCacheStats();
        $this->assertSame(1, $stats['hits']);
        $this->assertSame(4, $stats['misses']);
    }

    public function test_clear_cache_resets_entries_and_counters(): void
    {
        $renderer = $this->makeRenderer();

        $renderer->render($this->schema('a'));
        $renderer->render($this->schema('a'));
        $renderer->clearCache();

        $stats = $renderer->getCacheStats();
        $this->assertSame(0, $stats['cache_size']);
        $this->assertSame(0, $stats['total_lookups']);
        $this->assertSame(0.0, $stats['hit_rate_percent']);

        $renderer->render($this->schema('a'));
        $this->assertSame(2, $this->widget->calls);
    }

    public function test_zero_max_cache_size_disables_caching(): void
    {
        $renderer = $this->makeRenderer(0, 300);

        $renderer->render($this->schema('a'));
        $renderer->render($this->schema('a'));

        $this->assertSame(2, $this->widget->calls);
        $this->assertSame(0, $renderer->getCacheStats()['cache_size']);
    }
}
