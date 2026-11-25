<?php

namespace Tests\Unit;

use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Models\Prompt;
use App\Modules\Chat\Repositories\PromptRepository;
use App\Modules\Chat\Services\GuardrailSettingsManager;
use App\Modules\Chat\Services\PromptBuilder;
use Mockery;
use Tests\TestCase;

class PromptBuilderLanguageDirectiveTest extends TestCase
{
    private function builderWithBasePrompt(string $content, bool $languageEnabled): PromptBuilder
    {
        $guardrails = Mockery::mock(GuardrailSettingsManager::class);
        $guardrails->shouldReceive('isEnabled')
            ->with('language_enabled')
            ->andReturn($languageEnabled);

        $prompts = Mockery::mock(PromptRepository::class);
        $prompts->shouldReceive('getActiveBasePrompt')
            ->andReturn(new Prompt(['content' => $content, 'is_active' => true]));
        $prompts->shouldReceive('getActiveTopicPrompt')
            ->andReturn(null);

        return new PromptBuilder(
            Mockery::mock(RagRetrieverInterface::class),
            $prompts,
            $guardrails
        );
    }

    public function test_persian_directive_present_when_language_guardrail_enabled(): void
    {
        $builder = $this->builderWithBasePrompt('Base persona. {{user_language}}', true);

        $result = $builder->buildSystemPrompt('chat', ['user_language' => 'Persian']);

        $this->assertStringContainsString('Language directive', $result);
        $this->assertStringContainsString('ENTIRELY in Persian', $result);
        $this->assertStringContainsString('Never switch to English', $result);
    }

    public function test_english_directive_present_when_language_guardrail_enabled(): void
    {
        $builder = $this->builderWithBasePrompt('Base persona. {{user_language}}', true);

        $result = $builder->buildSystemPrompt('chat', ['user_language' => 'English']);

        $this->assertStringContainsString('Language directive', $result);
        $this->assertStringContainsString('Respond in English only', $result);
    }

    public function test_directive_absent_when_language_guardrail_disabled(): void
    {
        $builder = $this->builderWithBasePrompt('Base persona. {{user_language}}', false);

        $result = $builder->buildSystemPrompt('chat', ['user_language' => 'Persian']);

        $this->assertStringNotContainsString('Language directive', $result);
        $this->assertStringNotContainsString('Never switch to English', $result);
    }

    public function test_directive_guarantees_system_prompt_when_no_base_template(): void
    {
        $guardrails = Mockery::mock(GuardrailSettingsManager::class);
        $guardrails->shouldReceive('isEnabled')->with('language_enabled')->andReturn(true);

        $prompts = Mockery::mock(PromptRepository::class);
        $prompts->shouldReceive('getActiveBasePrompt')->andReturn(null);
        $prompts->shouldReceive('getActiveTopicPrompt')->andReturn(null);

        $builder = new PromptBuilder(Mockery::mock(RagRetrieverInterface::class), $prompts, $guardrails);

        $result = $builder->buildSystemPrompt('chat', ['user_language' => 'Persian']);

        $this->assertNotSame('', $result);
        $this->assertStringContainsString('ENTIRELY in Persian', $result);
    }
}
