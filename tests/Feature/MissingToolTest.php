<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Contracts\ToolInterface;
use App\Modules\Chat\Tools\MissingTool;
use Tests\TestCase;

/**
 * MissingTool Feature Tests (TASK-205)
 *
 * Verifies that MissingTool signals missing capability, is general domain
 * read-only, and returns a user-facing message instead of hallucinating.
 */
class MissingToolTest extends TestCase
{
    public function test_tool_implements_tool_interface(): void
    {
        $tool = new MissingTool();
        $this->assertInstanceOf(ToolInterface::class, $tool);
    }

    public function test_tool_name_is_missing_tool(): void
    {
        $tool = new MissingTool();
        $this->assertSame('missing_tool', $tool->name());
    }

    public function test_tool_is_read_only(): void
    {
        $tool = new MissingTool();
        $this->assertFalse($tool->isWrite());
    }

    public function test_tool_definition_has_schema(): void
    {
        $tool = new MissingTool();
        $schema = $tool->schema();

        $this->assertArrayHasKey('type', $schema);
        $this->assertSame('object', $schema['type']);
        $this->assertArrayHasKey('properties', $schema);
        $this->assertArrayHasKey('tool_name', $schema['properties']);
        $this->assertArrayHasKey('reason', $schema['properties']);
    }

    public function test_execute_returns_user_facing_message(): void
    {
        $tool = new MissingTool();
        $result = $tool->execute([
            'tool_name' => 'weather_lookup',
            'reason' => 'No weather API configured',
        ]);

        $this->assertArrayHasKey('message', $result);
        $this->assertIsString($result['message']);
        $this->assertStringContainsString('missing', strtolower($result['message']));
        $this->assertArrayHasKey('suggested_tool', $result);
        $this->assertSame('weather_lookup', $result['suggested_tool']);
    }

    public function test_execute_breaks_loop_indicator(): void
    {
        $tool = new MissingTool();
        $result = $tool->execute([
            'tool_name' => 'unknown_capability',
            'reason' => 'Not implemented',
        ]);

        // MissingTool should indicate the loop should break
        $this->assertArrayHasKey('break_loop', $result);
        $this->assertTrue($result['break_loop']);
    }
}
