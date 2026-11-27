<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Models\Prompt;
use Database\Seeders\PromptSeeder;
use Tests\TestCase;

/**
 * System Prompt Feature Tests (TASK-211)
 *
 * Verifies that the base.persona prompt includes:
 * 1. missing_tool instruction with tool_name and reason
 * 2. no-hallucination rule for unavailable data
 * 3. chaining preference: search_net → city_lookup → sort_by → final_answer
 */
class SystemPromptTest extends TestCase
{
    public function test_base_persona_includes_missing_tool_instruction(): void
    {
        $this->seed(PromptSeeder::class);

        $prompt = Prompt::where('slug', 'base.persona')
            ->where('is_active', true)
            ->first();

        $this->assertNotNull($prompt, 'base.persona prompt should exist and be active');
        $this->assertStringContainsString('missing_tool', $prompt->content);
        $this->assertStringContainsString('tool_name', $prompt->content);
        $this->assertStringContainsString('reason', $prompt->content);
    }

    public function test_base_persona_includes_no_hallucination_rule(): void
    {
        $this->seed(PromptSeeder::class);

        $prompt = Prompt::where('slug', 'base.persona')
            ->where('is_active', true)
            ->first();

        $this->assertNotNull($prompt);
        $this->assertStringContainsString('hallucinat', strtolower($prompt->content));
    }

    public function test_base_persona_includes_tool_chaining_preference(): void
    {
        $this->seed(PromptSeeder::class);

        $prompt = Prompt::where('slug', 'base.persona')
            ->where('is_active', true)
            ->first();

        $this->assertNotNull($prompt);
        $this->assertStringContainsString('search_net', $prompt->content);
        $this->assertStringContainsString('city_lookup', $prompt->content);
        $this->assertStringContainsString('sort_by', $prompt->content);
        $this->assertStringContainsString('final_answer', $prompt->content);
    }
}
