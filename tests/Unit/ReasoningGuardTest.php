<?php

namespace Tests\Unit;

use App\Modules\Chat\Services\ReasoningGuard;
use Tests\TestCase;

class ReasoningGuardTest extends TestCase
{
    private ReasoningGuard $guard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guard = new ReasoningGuard;
    }

    public function test_strips_english_cot_for_persian_user_lang(): void
    {
        $cot = 'We have the tool response. We need to produce final answer in Persian. Let me think about this...';
        $result = $this->guard->inspect($cot, 'chat', 'persian');

        $this->assertTrue($result['was_reasoning']);
        $this->assertTrue($result['used_fallback'] || $result['content'] === '');
        $this->assertEquals('', $result['content']);
    }

    public function test_passes_clean_persian_content_unchanged(): void
    {
        $persian = 'چندین مهندس نفت با تجربه در دسترس هستند.';
        $result = $this->guard->inspect($persian, 'chat', 'persian');

        $this->assertFalse($result['was_reasoning']);
        $this->assertEquals($persian, $result['content']);
    }

    public function test_handles_final_answer_marker_after_cot(): void
    {
        // Content must START with CoT marker to be detected as reasoning
        $withMarker = 'We need to analyze this. Final Answer: This is the actual answer in Persian.';
        $result = $this->guard->inspect($withMarker, 'chat', 'persian');

        $this->assertTrue($result['was_reasoning']);
        $this->assertEquals('This is the actual answer in Persian.', $result['content']);
    }

    public function test_gates_english_content_when_user_lang_is_english(): void
    {
        $english = 'We have the tool response. The answer is ready.';
        $result = $this->guard->inspect($english, 'chat', 'english');

        $this->assertTrue($result['was_reasoning']);
        $this->assertEquals('', $result['content']);
    }

    public function test_preserves_content_after_persian_final_answer_marker(): void
    {
        $mixed = 'We have the tool response. پاسخ نهایی: این جواب به فارسی است.';
        $result = $this->guard->inspect($mixed, 'chat', 'persian');

        $this->assertTrue($result['was_reasoning']);
        // Content AFTER the marker is extracted, marker itself is not included
        $this->assertEquals('این جواب به فارسی است.', $result['content']);
    }

    public function test_strips_standard_think_tags(): void
    {
        $thinkTag = '<?xml version="1.0"?><think>This is internal reasoning</think>Actual answer here.';
        $result = $this->guard->inspect($thinkTag, 'chat', 'persian');

        $this->assertTrue($result['was_reasoning']);
        // No final answer marker -> empty content (per plan)
        $this->assertEquals('', $result['content']);
    }

    public function test_strips_think_tags_with_final_answer(): void
    {
        $thinkTag = '<?xml version="1.0"?><think>This is internal reasoning</think>Final Answer: Actual answer here.';
        $result = $this->guard->inspect($thinkTag, 'chat', 'persian');

        $this->assertTrue($result['was_reasoning']);
        $this->assertEquals('Actual answer here.', $result['content']);
    }

    public function test_strips_bold_think_markers(): void
    {
        $boldThink = '**think: Let me analyze this** The actual response.';
        $result = $this->guard->inspect($boldThink, 'chat', 'persian');

        $this->assertTrue($result['was_reasoning']);
        // No final answer marker -> empty content (per plan)
        $this->assertEquals('', $result['content']);
    }

    public function test_strips_bold_think_markers_with_final_answer(): void
    {
        $boldThink = '**think: Let me analyze this** Final Answer: The actual response.';
        $result = $this->guard->inspect($boldThink, 'chat', 'persian');

        $this->assertTrue($result['was_reasoning']);
        $this->assertEquals('The actual response.', $result['content']);
    }

    public function test_persian_final_answer_marker(): void
    {
        $persianMarker = 'استدلال داخلی... پاسخ نهایی: جواب درست این است.';
        $result = $this->guard->inspect($persianMarker, 'chat', 'persian');

        $this->assertTrue($result['was_reasoning']);
        $this->assertEquals('جواب درست این است.', $result['content']);
    }

    public function test_empty_content_returns_empty_without_reasoning_flag(): void
    {
        $result = $this->guard->inspect('', 'chat', 'persian');

        $this->assertFalse($result['was_reasoning']);
        $this->assertEquals('', $result['content']);
    }

    public function test_null_user_lang_uses_marker_only_detection(): void
    {
        $cot = 'We need to analyze this step by step.';
        $result = $this->guard->inspect($cot, 'chat', null);

        $this->assertTrue($result['was_reasoning']);
        $this->assertEquals('', $result['content']);
    }

    public function test_code_content_with_persian_lang_not_stripped(): void
    {
        $code = "```python\ndef hello():\n    print('hello')\n```";
        $result = $this->guard->inspect($code, 'chat', 'persian');

        $this->assertFalse($result['was_reasoning']);
        $this->assertEquals($code, $result['content']);
    }

    public function test_mixed_persian_english_content_preserved(): void
    {
        $mixed = 'Here are the results: مهارسی ۳ エンジニア。';
        $result = $this->guard->inspect($mixed, 'chat', 'persian');

        $this->assertFalse($result['was_reasoning']);
        $this->assertEquals($mixed, $result['content']);
    }

    public function test_analysis_tag_stripped(): void
    {
        $analysis = '<analysis>Let me analyze the user request</analysis>Final Answer: The analysis is complete.';
        $result = $this->guard->inspect($analysis, 'chat', 'persian');

        $this->assertTrue($result['was_reasoning']);
        $this->assertEquals('The analysis is complete.', $result['content']);
    }

    public function test_internal_tag_stripped(): void
    {
        $internal = '<internal>Internal monologue here</internal>Final Answer: Done.';
        $result = $this->guard->inspect($internal, 'chat', 'persian');

        $this->assertTrue($result['was_reasoning']);
        $this->assertEquals('Done.', $result['content']);
    }
}
