<?php

namespace Tests\Unit;

use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Services\GuardrailSettingsManager;
use App\Modules\Chat\Services\PromptBuilder;
use Mockery;
use Tests\TestCase;

class PromptBuilderPrivacyTest extends TestCase
{
    public function test_privacy_rule_included_when_candidate_names_disabled(): void
    {
        $guardrails = Mockery::mock(GuardrailSettingsManager::class);
        $guardrails->shouldReceive('isEnabled')->with('candidate_names_enabled', null)->andReturn(false);

        $builder = new PromptBuilder(
            Mockery::mock(RagRetrieverInterface::class),
            null,
            $guardrails
        );

        $result = $builder->formatContext([
            ['content' => 'Some context about job posts.'],
        ]);

        $this->assertStringContainsString('PRIVACY RULE', $result);
        $this->assertStringContainsString('Never reveal or fabricate candidate names', $result);
    }

    public function test_privacy_rule_omitted_when_candidate_names_enabled(): void
    {
        $guardrails = Mockery::mock(GuardrailSettingsManager::class);
        $guardrails->shouldReceive('isEnabled')->with('candidate_names_enabled', null)->andReturn(true);

        $builder = new PromptBuilder(
            Mockery::mock(RagRetrieverInterface::class),
            null,
            $guardrails
        );

        $result = $builder->formatContext([
            ['content' => 'Some context about job posts.'],
        ]);

        $this->assertStringNotContainsString('PRIVACY RULE', $result);
        $this->assertStringNotContainsString('Never reveal or fabricate candidate names', $result);
    }

    public function test_no_context_returns_fallback_without_privacy_rule_when_enabled(): void
    {
        $guardrails = Mockery::mock(GuardrailSettingsManager::class);
        $guardrails->shouldReceive('isEnabled')->with('candidate_names_enabled', null)->andReturn(true);

        $builder = new PromptBuilder(
            Mockery::mock(RagRetrieverInterface::class),
            null,
            $guardrails
        );

        $result = $builder->formatContext([]);

        $this->assertStringContainsString('No relevant context available', $result);
        $this->assertStringNotContainsString('PRIVACY RULE', $result);
    }

    public function test_intent_is_forwarded_to_the_guardrail_manager(): void
    {
        $guardrails = Mockery::mock(GuardrailSettingsManager::class);
        $guardrails->shouldReceive('isEnabled')
            ->once()
            ->with('candidate_names_enabled', 'candidate_search')
            ->andReturn(true);

        $builder = new PromptBuilder(
            Mockery::mock(RagRetrieverInterface::class),
            null,
            $guardrails
        );

        $result = $builder->formatContext([
            ['content' => 'Some context about candidates.'],
        ], 'candidate_search');

        $this->assertStringNotContainsString('PRIVACY RULE', $result);
    }

    public function test_privacy_rule_included_when_intent_is_not_allowlisted(): void
    {
        $guardrails = Mockery::mock(GuardrailSettingsManager::class);
        $guardrails->shouldReceive('isEnabled')
            ->once()
            ->with('candidate_names_enabled', 'general_chat')
            ->andReturn(false);

        $builder = new PromptBuilder(
            Mockery::mock(RagRetrieverInterface::class),
            null,
            $guardrails
        );

        $result = $builder->formatContext([
            ['content' => 'Some context about candidates.'],
        ], 'general_chat');

        $this->assertStringContainsString('PRIVACY RULE', $result);
    }
}
