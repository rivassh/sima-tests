<?php

namespace Tests\Unit;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Models\Prompt;
use App\Modules\Chat\Repositories\PromptRepository;
use App\Modules\Chat\Services\DomainRegistry;
use App\Modules\Chat\Services\IntentParser;
use App\Modules\Chat\Services\LLMClassifier;
use Mockery;
use Tests\TestCase;

class LLMClassifierTest extends TestCase
{
    public function test_classifier_returns_llm_intent_when_valid_json(): void
    {
        $provider = Mockery::mock(ChatProviderInterface::class);
        $provider->shouldReceive('complete')->once()->andReturn([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'intent' => 'candidate_search',
                    'confidence' => 0.9,
                    'reasoning' => 'user wants candidates',
                    'suggested_tools' => ['candidates'],
                    'extracted_params' => ['skills' => [], 'location' => null],
                ])],
                'finish_reason' => 'stop',
            ]],
        ]);

        $repo = Mockery::mock(PromptRepository::class);
        $repo->shouldReceive('getClassifierPrompt')->andReturn(new Prompt(['content' => 'classify']));
        $repo->shouldReceive('renderTemplate')->andReturnUsing(fn ($content) => $content);

        $domainRegistry = Mockery::mock(DomainRegistry::class);
        $domainRegistry->shouldReceive('hasIntent')->with('candidate_search')->andReturn(true);
        $domainRegistry->shouldReceive('intentNames')->andReturn(['candidate_search', 'job_count', 'job_description', 'active_jobs', 'job_title_search', 'job_history', 'job_changes', 'job_application_count', 'chat']);
        $domainRegistry->shouldReceive('allIntentMetadata')->andReturn([
            'candidate_search' => [
                'description' => 'User wants to find or recruit candidates.',
                'examples' => ['Find candidates'],
                'collection' => 'candidates',
            ],
        ]);

        $classifier = new LLMClassifier($provider, $repo, new IntentParser, $domainRegistry);

        $result = $classifier->classify([['role' => 'user', 'content' => 'پیدا کن مهندس مکانیک']]);

        $this->assertSame('candidate_search', $result['intent']);
        $this->assertSame('candidates', $result['collection']);
        $this->assertSame(0.9, $result['confidence']);
        $this->assertSame(['candidates'], $result['suggested_tools']);
    }

    public function test_classifier_falls_back_to_chat_on_bad_json(): void
    {
        $provider = Mockery::mock(ChatProviderInterface::class);
        $provider->shouldReceive('complete')->once()->andReturn([
            'choices' => [[
                'message' => ['content' => 'not json at all'],
                'finish_reason' => 'stop',
            ]],
        ]);

        $repo = Mockery::mock(PromptRepository::class);
        $repo->shouldReceive('getClassifierPrompt')->andReturn(new Prompt(['content' => 'classify']));
        $repo->shouldReceive('renderTemplate')->andReturnUsing(fn ($content) => $content);

        $domainRegistry = Mockery::mock(DomainRegistry::class);
        $domainRegistry->shouldReceive('hasIntent')->with('candidate_search')->andReturn(true);
        $domainRegistry->shouldReceive('intentNames')->andReturn(['candidate_search', 'job_count', 'job_description', 'active_jobs', 'job_title_search', 'job_history', 'job_changes', 'job_application_count', 'chat']);
        $domainRegistry->shouldReceive('allIntentMetadata')->andReturn([
            'candidate_search' => [
                'description' => 'User wants to find or recruit candidates.',
                'examples' => ['Find candidates'],
                'collection' => 'candidates',
            ],
        ]);

        $classifier = new LLMClassifier($provider, $repo, new IntentParser, $domainRegistry);

        $result = $classifier->classify([['role' => 'user', 'content' => 'چند شغل داریم؟']]);

        // Unparseable LLM output falls back to the deterministic parser, which
        // now returns the generic chat intent (no keyword-based guessing).
        $this->assertSame('chat', $result['intent']);
        $this->assertNull($result['collection']);
    }

    public function test_classifier_falls_back_on_low_confidence(): void
    {
        $provider = Mockery::mock(ChatProviderInterface::class);
        $provider->shouldReceive('complete')->once()->andReturn([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'intent' => 'candidate_search',
                    'confidence' => 0.4,
                    'reasoning' => 'unsure',
                    'suggested_tools' => [],
                    'extracted_params' => [],
                ])],
                'finish_reason' => 'stop',
            ]],
        ]);

        $repo = Mockery::mock(PromptRepository::class);
        $repo->shouldReceive('getClassifierPrompt')->andReturn(new Prompt(['content' => 'classify']));
        $repo->shouldReceive('renderTemplate')->andReturnUsing(fn ($content) => $content);

        $domainRegistry = Mockery::mock(DomainRegistry::class);
        $domainRegistry->shouldReceive('hasIntent')->with('candidate_search')->andReturn(true);
        $domainRegistry->shouldReceive('intentNames')->andReturn(['candidate_search', 'job_count', 'job_description', 'active_jobs', 'job_title_search', 'job_history', 'job_changes', 'job_application_count', 'chat']);
        $domainRegistry->shouldReceive('allIntentMetadata')->andReturn([
            'candidate_search' => [
                'description' => 'User wants to find or recruit candidates.',
                'examples' => ['Find candidates'],
                'collection' => 'candidates',
            ],
        ]);

        $classifier = new LLMClassifier($provider, $repo, new IntentParser, $domainRegistry);

        $result = $classifier->classify([['role' => 'user', 'content' => 'سلام']]);

        // Low confidence (< 0.7) falls back to deterministic IntentParser -> 'chat'
        $this->assertSame('chat', $result['intent']);
    }

    public function test_classifier_uses_default_prompt_when_db_missing(): void
    {
        $provider = Mockery::mock(ChatProviderInterface::class);
        $provider->shouldReceive('complete')->once()->andReturn([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'intent' => 'chat', 'confidence' => 0.9, 'reasoning' => 'hi',
                    'suggested_tools' => [], 'extracted_params' => [],
                ])],
                'finish_reason' => 'stop',
            ]],
        ]);

        $repo = Mockery::mock(PromptRepository::class);
        $repo->shouldReceive('getClassifierPrompt')->andReturn(null);
        $repo->shouldReceive('renderTemplate')->andReturnUsing(fn ($content) => $content);

        $domainRegistry = Mockery::mock(DomainRegistry::class);
        $domainRegistry->shouldReceive('hasIntent')->with('chat')->andReturn(true);
        $domainRegistry->shouldReceive('intentNames')->andReturn(['candidate_search', 'job_count', 'job_description', 'active_jobs', 'job_title_search', 'job_history', 'job_changes', 'job_application_count', 'chat']);
        $domainRegistry->shouldReceive('allIntentMetadata')->andReturn([
            'candidate_search' => [
                'description' => 'User wants to find or recruit candidates.',
                'examples' => ['Find candidates'],
                'collection' => 'candidates',
            ],
        ]);

        $classifier = new LLMClassifier($provider, $repo, new IntentParser, $domainRegistry);

        $result = $classifier->classify([['role' => 'user', 'content' => 'سلام']]);

        $this->assertSame('chat', $result['intent']);
    }

    public function test_classifier_disabled_returns_chat(): void
    {
        $this->app['config']->set('chat.classifier.enabled', false);

        $provider = Mockery::mock(ChatProviderInterface::class);
        $provider->shouldReceive('complete')->never();

        $repo = Mockery::mock(PromptRepository::class);
        $repo->shouldReceive('getClassifierPrompt')->never();

        $domainRegistry = Mockery::mock(DomainRegistry::class);

        $classifier = new LLMClassifier($provider, $repo, new IntentParser, $domainRegistry);

        $result = $classifier->classify([['role' => 'user', 'content' => 'چند شغل داریم؟']]);

        // With the LLM classifier disabled, the deterministic parser returns
        // the generic chat intent (no keyword-based guessing).
        $this->assertSame('chat', $result['intent']);
        $this->assertNull($result['collection']);
    }
}
