<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Contracts\ToolInterface;
use App\Modules\Chat\Tools\SortByTool;
use Tests\TestCase;

/**
 * SortByTool Feature Tests (TASK-204)
 *
 * Verifies that SortByTool ranks/filters a list of items by criterion
 * and reports when location data is not available.
 */
class SortByToolTest extends TestCase
{
    public function test_tool_implements_tool_interface(): void
    {
        $tool = new SortByTool();
        $this->assertInstanceOf(ToolInterface::class, $tool);
    }

    public function test_tool_name_is_sort_by(): void
    {
        $tool = new SortByTool();
        $this->assertSame('sort_by', $tool->name());
    }

    public function test_tool_is_read_only(): void
    {
        $tool = new SortByTool();
        $this->assertFalse($tool->isWrite());
    }

    public function test_tool_definition_has_schema(): void
    {
        $tool = new SortByTool();
        $schema = $tool->schema();

        $this->assertArrayHasKey('type', $schema);
        $this->assertSame('object', $schema['type']);
        $this->assertArrayHasKey('properties', $schema);
        $this->assertArrayHasKey('items', $schema['properties']);
        $this->assertArrayHasKey('criterion', $schema['properties']);
    }

    public function test_sort_by_ranks_items_by_criterion(): void
    {
        $tool = new SortByTool();
        $result = $tool->execute([
            'items' => [
                ['name' => 'A', 'relevance_score' => 0.3],
                ['name' => 'B', 'relevance_score' => 0.9],
                ['name' => 'C', 'relevance_score' => 0.6],
            ],
            'criterion' => 'relevance_score',
        ]);

        $this->assertArrayHasKey('sorted', $result);
        $this->assertSame('B', $result['sorted'][0]['name']);
        $this->assertSame('C', $result['sorted'][1]['name']);
        $this->assertSame('A', $result['sorted'][2]['name']);
    }

    public function test_sort_by_reports_no_data_when_empty(): void
    {
        $tool = new SortByTool();
        $result = $tool->execute([
            'items' => [],
            'criterion' => 'relevance_score',
        ]);

        $this->assertArrayHasKey('sorted', $result);
        $this->assertSame([], $result['sorted']);
        $this->assertArrayHasKey('message', $result);
        $this->assertStringContainsString('no data', strtolower($result['message']));
    }

    public function test_sort_by_handles_missing_criterion_gracefully(): void
    {
        $tool = new SortByTool();
        $result = $tool->execute([
            'items' => [
                ['name' => 'A'],
                ['name' => 'B'],
            ],
            'criterion' => 'nonexistent_field',
        ]);

        $this->assertArrayHasKey('sorted', $result);
        $this->assertIsArray($result['sorted']);
    }
}
