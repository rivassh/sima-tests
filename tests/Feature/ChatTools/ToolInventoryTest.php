<?php

declare(strict_types=1);

namespace Tests\Feature\ChatTools;

use App\Modules\Chat\Tools\ToolRegistry;
use App\Modules\Chat\Tools\ToolValidationException;
use Illuminate\Support\Collection;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * task-wbs-015 — verify registration and execution of existing chat tools.
 *
 * Guards the container-built inventory: every tool class that ships with the
 * chat module must be registered, export a usable OpenAI function definition,
 * and be dispatchable (or validated) through the single ToolRegistry path.
 */
class ToolInventoryTest extends TestCase
{
    use RefreshDatabase;
    private const EXPECTED_TOOLS = [
        // general / ui / search
        'render_dynamic_ui',
        'retrieve_context',
        'final_answer',
        'vector_search',
        'hybrid_search',
        'sort_by',
        'search_net',
        'missing_tool',
        // talent domain
        'candidates',
        'screen_candidate',
        'job_analysis',
        'schedule_interview',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['chat.tools.enabled' => true]);
    }

    private function registry(): ToolRegistry
    {
        return $this->app->make(ToolRegistry::class);
    }

    public function test_every_existing_tool_is_registered_and_enabled(): void
    {
        $registry = $this->registry();

        foreach (self::EXPECTED_TOOLS as $name) {
            $this->assertTrue($registry->has($name), "Tool [{$name}] is not registered");
            $this->assertTrue($registry->isEnabled($name), "Tool [{$name}] is registered but disabled");
        }
    }

    public function test_every_registered_tool_exports_a_valid_definition(): void
    {
        $registry = $this->registry();

        $definitions = collect($registry->definitions())
            ->mapWithKeys(fn (array $definition): array => [$definition['function']['name'] => $definition]);

        foreach ($registry->names() as $name) {
            $this->assertTrue($definitions->has($name), "Tool [{$name}] is registered but not exported");

            /** @var array{function: array{name: string, description: string, parameters: array<string, mixed>}} $definition */
            $definition = $definitions->get($name);
            $function = $definition['function'];

            $this->assertSame($name, $function['name']);
            $this->assertNotSame('', trim($function['description']), "Tool [{$name}] has no description");
            $this->assertSame('object', $function['parameters']['type'] ?? null, "Tool [{$name}] schema must be an object");
            $this->assertArrayHasKey('properties', $function['parameters'], "Tool [{$name}] schema has no properties");
        }

        $this->assertCount(count($registry->names()), $definitions);
    }

    public function test_registered_tools_execute_through_the_registry(): void
    {
        $registry = $this->registry();

        $sorted = $registry->call('sort_by', [
            'items' => [
                ['id' => 1, 'score' => 0.2],
                ['id' => 2, 'score' => 0.9],
                ['id' => 3, 'score' => 0.5],
            ],
            'criterion' => 'score',
        ]);
        $this->assertSame([2, 3, 1], array_column($sorted['sorted'], 'id'));

        $missing = $registry->call('missing_tool', [
            'tool_name' => 'calendar_booking',
            'reason' => 'capability not implemented',
        ]);
        $this->assertTrue($missing['break_loop']);
        $this->assertStringContainsString('calendar_booking', $missing['message']);
    }

    public function test_invalid_arguments_are_rejected_before_execution(): void
    {
        $this->expectException(ToolValidationException::class);

        $this->registry()->call('sort_by', ['items' => 'not-an-array']);
    }

    public function test_definitions_respect_domain_filtering(): void
    {
        $registry = $this->registry();

        $general = $this->names($registry->definitions(null, 'general'));
        $talent = $this->names($registry->definitions(null, 'talent'));

        $this->assertContains('final_answer', $general);
        $this->assertContains('sort_by', $general);
        $this->assertContains('missing_tool', $general);
        $this->assertNotContains('candidates', $general);

        $this->assertContains('candidates', $talent);
        $this->assertContains('schedule_interview', $talent);
        $this->assertContains('final_answer', $talent);
    }

    /**
     * @param  array<int, array{function: array{name: string}}>  $definitions
     * @return array<int, string>
     */
    private function names(array $definitions): array
    {
        return Collection::make($definitions)->pluck('function.name')->all();
    }
}
