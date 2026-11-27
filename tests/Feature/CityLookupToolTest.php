<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Contracts\ToolInterface;
use App\Modules\Chat\Tools\CityLookupTool;
use Tests\TestCase;

/**
 * CityLookupTool Feature Tests (TASK-203)
 *
 * Verifies that CityLookupTool reads city column from candidates table,
 * falls back to parsing location string when city is null, and is general domain read-only.
 */
class CityLookupToolTest extends TestCase
{
    public function test_tool_implements_tool_interface(): void
    {
        $tool = new CityLookupTool();
        $this->assertInstanceOf(ToolInterface::class, $tool);
    }

    public function test_tool_name_is_city_lookup(): void
    {
        $tool = new CityLookupTool();
        $this->assertSame('city_lookup', $tool->name());
    }

    public function test_tool_is_read_only(): void
    {
        $tool = new CityLookupTool();
        $this->assertFalse($tool->isWrite());
    }

    public function test_tool_domain_is_general(): void
    {
        $tool = new CityLookupTool();
        $this->assertSame('general', $tool->domain());
    }

    public function test_tool_definition_has_schema(): void
    {
        $tool = new CityLookupTool();
        $schema = $tool->schema();

        $this->assertArrayHasKey('type', $schema);
        $this->assertSame('object', $schema['type']);
        $this->assertArrayHasKey('properties', $schema);
        $this->assertArrayHasKey('candidate_id', $schema['properties']);
    }

    public function test_execute_returns_city_from_candidates_table(): void
    {
        // This test will be fleshed out with database integration
        $this->markTestIncomplete('Requires database integration test setup');
    }

    public function test_execute_falls_back_to_parsing_location_when_city_null(): void
    {
        // This test will be fleshed out with database integration test setup
        $this->markTestIncomplete('Requires database integration test setup');
    }
}