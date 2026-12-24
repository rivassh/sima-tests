<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Candidate;
use App\Modules\Chat\Contracts\ToolInterface;
use App\Modules\Chat\Tools\CityLookupTool;
use Illuminate\Support\Str;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * CityLookupTool Feature Tests (TASK-203)
 *
 * Verifies that CityLookupTool reads city column from candidates table,
 * falls back to parsing location string when city is null, and is general domain read-only.
 */
class CityLookupToolTest extends TestCase
{
    use RefreshDatabase;
    public function test_tool_implements_tool_interface(): void
    {
        $tool = new CityLookupTool;
        $this->assertInstanceOf(ToolInterface::class, $tool);
    }

    public function test_tool_name_is_city_lookup(): void
    {
        $tool = new CityLookupTool;
        $this->assertSame('city_lookup', $tool->name());
    }

    public function test_tool_is_read_only(): void
    {
        $tool = new CityLookupTool;
        $this->assertFalse($tool->isWrite());
    }

    public function test_tool_domain_is_general(): void
    {
        $tool = new CityLookupTool;
        $this->assertSame('general', $tool->domain());
    }

    public function test_tool_definition_has_schema(): void
    {
        $tool = new CityLookupTool;
        $schema = $tool->schema();

        $this->assertArrayHasKey('type', $schema);
        $this->assertSame('object', $schema['type']);
        $this->assertArrayHasKey('properties', $schema);
        $this->assertArrayHasKey('candidate_id', $schema['properties']);
    }

    public function test_execute_returns_city_from_candidates_table(): void
    {
        $candidate = Candidate::create([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-city-1',
            'source' => 'test',
            'full_name' => 'City Set Candidate',
            'city' => 'Shiraz',
            'location' => 'Tehran, Iran',
        ]);

        $tool = new CityLookupTool;
        $result = $tool->execute(['candidate_id' => $candidate->id]);

        $this->assertSame('Shiraz', $result['city']);
        $this->assertSame('database', $result['source']);
    }

    public function test_execute_falls_back_to_parsing_location_when_city_null(): void
    {
        $candidate = Candidate::create([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-city-2',
            'source' => 'test',
            'full_name' => 'Location Only Candidate',
            'city' => null,
            'location' => 'Tehran, Iran',
        ]);

        $tool = new CityLookupTool;
        $result = $tool->execute(['candidate_id' => $candidate->id]);

        $this->assertSame('Tehran', $result['city']);
        $this->assertSame('parsed_from_location', $result['source']);
    }
}
