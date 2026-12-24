<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Services\ChatQueryService;
use ReflectionClass;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Unit tests for ChatQueryService::stripMonologue() — TASK-079 evidence.
 *
 * Verifies that raw internal monologue/thinking/reasoning content stripped from
 * LLM responses is correctly removed before any response leaves the service.
 */
class ChatQueryServiceStripMonologueTest extends TestCase
{
    use RefreshDatabase;
    /** @var \ReflectionMethod */
    protected $stripMonologueMethod;

    protected function setUp(): void
    {
        parent::setUp();
        $reflection = new ReflectionClass(ChatQueryService::class);
        $method = $reflection->getMethod('stripMonologue');
        $method->setAccessible(true);
        $this->stripMonologueMethod = $method;
    }

    public function test_strips_think_tags_no_space(): void
    {
        // Use chr(60) for '<' to avoid space issue in source
        $input = "Here is the answer" . chr(60) . "think>hidden" . chr(60) . "/think> done";
        $expected = "Here is the answerhidden done";

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($expected, $result);
    }

    public function test_think_tag_with_space_not_stripped(): void
    {
        $input = "Here is the answer< think>hidden< /think> done";
        $expected = $input;

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($expected, $result);
    }

    public function test_strips_bold_think_annotations(): void
    {
        $input = "Plain text **think: this is internal** more text";
        $expected = "Plain text  more text";

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($expected, $result);
    }

    public function test_strips_reasoning_keyword(): void
    {
        $input = "The reasoning behind this.";
        $expected = "The  behind this.";

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($expected, $result);
    }

    public function test_strips_thinking_keyword(): void
    {
        $input = "We are thinking about it.";
        $expected = "We are  about it.";

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($expected, $result);
    }

    public function test_strips_internal_keyword(): void
    {
        $input = "This is an internal thought.";
        $expected = "This is an  thought.";

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($expected, $result);
    }

    public function test_strips_monologue_keyword_case_insensitive(): void
    {
        $input = "Internal MONOLOGUE and external info.";
        $expected = "and external info.";

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($expected, $result);
    }

    public function test_strips_step_keyword(): void
    {
        $input = "Step 1 complete now.";
        $expected = "1 complete now.";

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($expected, $result);
    }

    public function test_strips_phase_keyword(): void
    {
        $input = "Phase 1 complete now.";
        $expected = "1 complete now.";

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($expected, $result);
    }

    public function test_strips_round_keyword(): void
    {
        $input = "Round 1 complete now.";
        $expected = "1 complete now.";

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($expected, $result);
    }

    public function test_returns_clean_content_unchanged_when_no_monologue_present(): void
    {
        $input = "This is a clean answer with no keywords.";

        $result = $this->invokeStripMonologue($input);

        $this->assertEquals($input, $result);
    }

    public function test_handles_empty_string(): void
    {
        $result = $this->invokeStripMonologue("");

        $this->assertEquals("", $result);
    }

    private function invokeStripMonologue(string $content): string
    {
        $reflection = new ReflectionClass(ChatQueryService::class);
        $instance = $reflection->newInstanceWithoutConstructor();

        return ($this->stripMonologueMethod)->invoke($instance, $content);
    }
}