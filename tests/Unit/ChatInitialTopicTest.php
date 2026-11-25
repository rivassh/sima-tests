<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Services\ChatQueryService;
use App\Modules\Chat\Services\ConversationHistoryService;
use App\Modules\Chat\Services\DomainRegistry;
use App\Modules\Chat\Services\IntentParser;
use App\Modules\Chat\Services\LLMClassifier;
use App\Modules\Chat\Services\PromptBuilder;
use App\Modules\Chat\Services\TopicRegistry;
use App\Modules\Chat\Tools\CandidatesTool;
use App\Modules\Chat\Tools\FinalAnswerTool;
use App\Modules\Chat\Tools\ToolRegistry;
use App\Modules\Chat\Models\ChatConversation;
use Mockery;
use Tests\TestCase;

/**
 * Regression coverage for TASK-108: chat topic persistence.
 *
 * When a conversation starts with a topic other than recruitment (e.g. health),
 * greetings and no-tool turns must use that stored initial topic instead of
 * falling back to the first-enabled topic (recruitment).
 */
class ChatInitialTopicTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_resolve_tools_uses_stored_initial_topic_when_topic_slug_null(): void
    {
        config(['chat.tools.enabled' => true]);

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        // Recruitment should NOT be selected when a stored initial topic exists.
        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldNotReceive('firstEnabledSlug');
        $topics->shouldReceive('get')->with('health')->andReturn([
            'allowed_tools' => ['retrieve_context'],
            'default_collection' => 'health',
        ]);

        $conversation = new ChatConversation;
        $conversation->context = ['initial_topic' => 'health'];

        $service = new ChatQueryService(
            Mockery::mock(ChatProviderInterface::class),
            Mockery::mock(IntentParser::class),
            Mockery::mock(LLMClassifier::class),
            Mockery::mock(PromptBuilder::class),
            Mockery::mock(RagRetrieverInterface::class),
            Mockery::mock(ConversationHistoryService::class),
            $registry,
            $topics,
            new DomainRegistry
        );

        // topic_slug is null; effective topic must come from stored context.
        $names = array_map(
            static fn (array $tool): string => (string) ($tool['function']['name'] ?? ''),
            $service->resolveTools(null, 'test-user', null, $conversation)
        );

        $this->assertContains('final_answer', $names);
        $this->assertNotContains('candidates', $names);
    }

    public function test_resolve_tools_falls_back_to_first_enabled_when_no_stored_topic(): void
    {
        config(['chat.tools.enabled' => true]);

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldReceive('firstEnabledSlug')->andReturn('recruitment')->once();
        $topics->shouldReceive('get')->with('recruitment')->andReturn([
            'allowed_tools' => ['candidates'],
            'default_collection' => 'jobvision-chat',
        ]);

        $conversation = new ChatConversation;
        $conversation->context = [];

        $service = new ChatQueryService(
            Mockery::mock(ChatProviderInterface::class),
            Mockery::mock(IntentParser::class),
            Mockery::mock(LLMClassifier::class),
            Mockery::mock(PromptBuilder::class),
            Mockery::mock(RagRetrieverInterface::class),
            Mockery::mock(ConversationHistoryService::class),
            $registry,
            $topics,
            new DomainRegistry
        );

        $names = array_map(
            static fn (array $tool): string => (string) ($tool['function']['name'] ?? ''),
            $service->resolveTools(null, 'test-user', null, $conversation)
        );

        $this->assertContains('candidates', $names);
    }

    public function test_explicit_topic_slug_overrides_stored_initial_topic(): void
    {
        config(['chat.tools.enabled' => true]);

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldNotReceive('firstEnabledSlug');
        $topics->shouldReceive('get')->with('test')->andReturn([
            'allowed_tools' => ['hybrid_search'],
            'default_collection' => 'test',
        ]);

        $conversation = new ChatConversation;
        $conversation->context = ['initial_topic' => 'health'];

        $service = new ChatQueryService(
            Mockery::mock(ChatProviderInterface::class),
            Mockery::mock(IntentParser::class),
            Mockery::mock(LLMClassifier::class),
            Mockery::mock(PromptBuilder::class),
            Mockery::mock(RagRetrieverInterface::class),
            Mockery::mock(ConversationHistoryService::class),
            $registry,
            $topics,
            new DomainRegistry
        );

        $names = array_map(
            static fn (array $tool): string => (string) ($tool['function']['name'] ?? ''),
            $service->resolveTools(null, 'test-user', 'test', $conversation)
        );

        $this->assertNotContains('candidates', $names);
        $this->assertNotContains('retrieve_context', $names);
    }

public function test_inject_system_prompt_uses_stored_initial_topic_for_greeting(): void
    {
        $this->seedBasePersona();

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldNotReceive('firstEnabledSlug');

        $conversation = new ChatConversation;
        $conversation->context = ['initial_topic' => 'health'];

        $service = $this->makeService($topics, $registry);

        // Verify resolveEffectiveTopic returns the stored initial_topic
        $reflection = new \ReflectionMethod($service, 'resolveEffectiveTopic');
        $reflection->setAccessible(true);

        $effectiveTopic = $reflection->invoke($service, null, $conversation);
        $this->assertSame('health', $effectiveTopic);

        // Also verify the full injectSystemPrompt path works with the stored topic
        $reflection2 = new \ReflectionMethod($service, 'injectSystemPrompt');
        $reflection2->setAccessible(true);

        $messages = [
            ['role' => 'user', 'content' => 'hello'],
        ];

        $result = $reflection2->invoke(
            $service,
            $messages,
            'chat',
            ['intent' => 'chat', 'collection' => null, 'query' => null, 'confidence' => 0.95, 'reasoning' => 'greeting', 'suggested_tools' => [], 'extracted_params' => []],
            null,
            $conversation
        );

        $this->assertNotEmpty($result);
        $this->assertSame('system', $result[0]['role']);
        // The mock expectation verifies that firstEnabledSlug is NOT called,
        // confirming the stored initial_topic is used instead of falling back
        // to the default recruitment topic.
    }

    protected function seedBasePersona(): void
    {
        \App\Modules\Chat\Models\Prompt::create([
            'slug' => 'base.persona',
            'name' => 'Base persona',
            'type' => 'base',
            'intent' => null,
            'content' => "You are ســـیــمـا, a helpful assistant for JobVision.\n\nThe user is writing in {{user_language}}. Respond in {{user_language}}.\n\n- If user_language is Persian, answer entirely in Persian.\n- If user_language is English, answer in English.\n\nCore principles:\n- Base every answer on the information returned by tools.\n- {{response_structure}}",
            'variables' => ['current_date', 'user_language', 'available_tools', 'response_structure'],
            'config' => [],
            'version' => 1,
            'is_active' => true,
            'is_default' => true,
            'description' => 'Test base persona',
        ]);
    }

    protected function makeService($topics, $registry): ChatQueryService
    {
        $mockProvider = $this->createMock(ChatProviderInterface::class);
        $mockRetriever = $this->createMock(RagRetrieverInterface::class);
        $intentParser = new IntentParser;
        $llmClassifier = $this->createMock(LLMClassifier::class);
        $promptBuilder = new PromptBuilder($mockRetriever, new \App\Modules\Chat\Repositories\PromptRepository(300));
        $history = $this->createMock(ConversationHistoryService::class);
        $domainRegistry = new DomainRegistry;

        return new ChatQueryService(
            $mockProvider,
            $intentParser,
            $llmClassifier,
            $promptBuilder,
            $mockRetriever,
            $history,
            $registry,
            $topics,
            $domainRegistry
        );
    }

    public function test_enforce_topic_persistence_rejects_topic_switch(): void
    {
        $this->seedBasePersona();

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldNotReceive('firstEnabledSlug');

        $conversation = new ChatConversation;
        $conversation->context = ['initial_topic' => 'health'];

        $service = $this->makeService($topics, $registry);

        // Try to switch from health to recruitment - should throw
        $reflection = new \ReflectionMethod($service, 'enforceTopicPersistence');
        $reflection->setAccessible(true);

        $this->expectException(\JsonException::class);
        $this->expectExceptionMessage('Topic switching is not allowed');

        $reflection->invoke($service, 'recruitment', $conversation);
    }

    public function test_enforce_topic_persistence_allows_same_topic(): void
    {
        $this->seedBasePersona();

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldNotReceive('firstEnabledSlug');

        $conversation = new ChatConversation;
        $conversation->context = ['initial_topic' => 'health'];

        $service = $this->makeService($topics, $registry);

        // Same topic should not throw
        $reflection = new \ReflectionMethod($service, 'enforceTopicPersistence');
        $reflection->setAccessible(true);

        $reflection->invoke($service, 'health', $conversation);
        $this->assertTrue(true); // No exception thrown
    }

    public function test_enforce_topic_persistence_allows_null_topic_slug(): void
    {
        $this->seedBasePersona();

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldNotReceive('firstEnabledSlug');

        $conversation = new ChatConversation;
        $conversation->context = ['initial_topic' => 'health'];

        $service = $this->makeService($topics, $registry);

        // Null topic slug should not throw (uses stored topic)
        $reflection = new \ReflectionMethod($service, 'enforceTopicPersistence');
        $reflection->setAccessible(true);

        $reflection->invoke($service, null, $conversation);
        $this->assertTrue(true); // No exception thrown
    }

    public function test_enforce_topic_persistence_allows_empty_conversation(): void
    {
        $this->seedBasePersona();

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);

        $conversation = new ChatConversation;
        $conversation->context = [];

        $service = $this->makeService($topics, $registry);

        // No stored topic - any topic slug should be allowed
        $reflection = new \ReflectionMethod($service, 'enforceTopicPersistence');
        $reflection->setAccessible(true);

        $reflection->invoke($service, 'recruitment', $conversation);
        $reflection->invoke($service, 'health', $conversation);
        $this->assertTrue(true); // No exception thrown
    }

    public function test_greeting_with_health_topic_returns_health_persona_not_job_help(): void
    {
        $this->seedBasePersona();

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);
        // Health topic should be used, not recruitment
        $topics->shouldNotReceive('firstEnabledSlug');
        $topics->shouldReceive('get')->with('health')->andReturn([
            'allowed_tools' => ['retrieve_context', 'vector_search', 'hybrid_search'],
            'default_collection' => 'health',
            'prompt_base_slug' => 'base.persona',
            'prompt_classifier_slug' => 'classifier.intent',
        ]);

        $conversation = new ChatConversation;
        $conversation->context = ['initial_topic' => 'health'];

        $service = $this->makeService($topics, $registry);

        // Simulate a greeting that triggers isObviousNoToolRequest
        $messages = [
            ['role' => 'user', 'content' => 'hello'],
        ];

        // Use reflection to test the private isObviousNoToolRequest method
        $reflection = new \ReflectionMethod($service, 'isObviousNoToolRequest');
        $reflection->setAccessible(true);
        $isNoTool = $reflection->invoke($service, $messages);
        $this->assertTrue($isNoTool, 'Greeting should be classified as no-tool request');

        // Test injectSystemPrompt uses health topic, not recruitment
        $reflection2 = new \ReflectionMethod($service, 'injectSystemPrompt');
        $reflection2->setAccessible(true);

        $result = $reflection2->invoke(
            $service,
            $messages,
            'chat',
            ['intent' => 'chat', 'collection' => null, 'query' => null, 'confidence' => 0.95, 'reasoning' => 'greeting', 'suggested_tools' => [], 'extracted_params' => []],
            null,
            $conversation
        );

        $this->assertNotEmpty($result);
        $this->assertSame('system', $result[0]['role']);

        // The system prompt should NOT contain job/candidate help text
        $systemPrompt = $result[0]['content'] ?? '';
        
        // These are phrases that would indicate job/candidate help (recruitment persona)
        $jobHelpPhrases = [
            'جستجوی یک شغل خاص',
            'پیدا کردن یک نامزد مناسب',
            'دنبال یک شغل یا موقعیت کاری',
            'جستجوی شغل',
            'یافتن کاندید',
        ];

        foreach ($jobHelpPhrases as $phrase) {
            $this->assertStringNotContainsString($phrase, $systemPrompt, 
                "System prompt should not contain job/candidate help phrase: $phrase");
        }

        // The prompt should contain health-related content or at least the base persona
        $this->assertStringContainsString('ســـیــمـا', $systemPrompt);
    }

    public function test_completeWithTools_returns_400_on_topic_switch(): void
    {
        $this->seedBasePersona();

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldNotReceive('firstEnabledSlug');
        $topics->shouldReceive('get')->with('health')->andReturn([
            'allowed_tools' => ['retrieve_context'],
            'default_collection' => 'health',
            'prompt_base_slug' => 'base.persona',
            'prompt_classifier_slug' => 'classifier.intent',
        ]);

        $conversation = new ChatConversation;
        $conversation->id = 1;
        $conversation->context = ['initial_topic' => 'health'];

        $mockHistory = $this->createMock(ConversationHistoryService::class);
        $mockHistory->method('resolveConversation')->willReturn($conversation);
        $mockHistory->method('recentMessages')->willReturn([]);
        $mockHistory->method('merge')->willReturnArgument(0);

        $mockProvider = $this->createMock(ChatProviderInterface::class);
        $mockRetriever = $this->createMock(RagRetrieverInterface::class);
        $intentParser = new IntentParser;
        $llmClassifier = $this->createMock(LLMClassifier::class);
        $llmClassifier->method('classify')->willReturn(['intent' => 'chat', 'collection' => null, 'query' => null, 'confidence' => 0.9, 'reasoning' => '', 'suggested_tools' => [], 'extracted_params' => []]);
        $promptBuilder = new PromptBuilder($mockRetriever, new \App\Modules\Chat\Repositories\PromptRepository(300));
        $domainRegistry = new DomainRegistry;

        $service = new ChatQueryService(
            $mockProvider,
            $intentParser,
            $llmClassifier,
            $promptBuilder,
            $mockRetriever,
            $mockHistory,
            $registry,
            $topics,
            $domainRegistry
        );

        // Attempt to switch from health to recruitment topic
        $response = $service->completeWithTools(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: 100,
            tools: [],
            conversationId: '1',
            userId: 'test-user',
            topicSlug: 'recruitment'  // Different from stored 'health'
        );

        $this->assertEquals(400, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('message', $data);
        $this->assertStringContainsString('Topic switching is not allowed', $data['message']);
    }

    public function test_complete_returns_400_on_topic_switch(): void
    {
        $this->seedBasePersona();

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldNotReceive('firstEnabledSlug');
        $topics->shouldReceive('get')->with('health')->andReturn([
            'allowed_tools' => ['retrieve_context'],
            'default_collection' => 'health',
            'prompt_base_slug' => 'base.persona',
            'prompt_classifier_slug' => 'classifier.intent',
        ]);

        $conversation = new ChatConversation;
        $conversation->id = 1;
        $conversation->context = ['initial_topic' => 'health'];

        $mockHistory = $this->createMock(ConversationHistoryService::class);
        $mockHistory->method('resolveConversation')->willReturn($conversation);
        $mockHistory->method('recentMessages')->willReturn([]);
        $mockHistory->method('merge')->willReturnArgument(0);

        $mockProvider = $this->createMock(ChatProviderInterface::class);
        $mockRetriever = $this->createMock(RagRetrieverInterface::class);
        $intentParser = new IntentParser;
        $llmClassifier = $this->createMock(LLMClassifier::class);
        $llmClassifier->method('classify')->willReturn(['intent' => 'chat', 'collection' => null, 'query' => null, 'confidence' => 0.9, 'reasoning' => '', 'suggested_tools' => [], 'extracted_params' => []]);
        $promptBuilder = new PromptBuilder($mockRetriever, new \App\Modules\Chat\Repositories\PromptRepository(300));
        $domainRegistry = new DomainRegistry;

        $service = new ChatQueryService(
            $mockProvider,
            $intentParser,
            $llmClassifier,
            $promptBuilder,
            $mockRetriever,
            $mockHistory,
            $registry,
            $topics,
            $domainRegistry
        );

        // Attempt to switch from health to recruitment topic
        $response = $service->complete(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: 100,
            conversationId: '1',
            userId: 'test-user',
            topicSlug: 'recruitment'  // Different from stored 'health'
        );

        $this->assertEquals(400, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('message', $data);
        $this->assertStringContainsString('Topic switching is not allowed', $data['message']);
    }

    public function test_completeWithCollection_allows_null_topic_slug(): void
    {
        $this->seedBasePersona();

        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

        $topics = Mockery::mock(TopicRegistry::class);
        // completeWithCollection doesn't accept topicSlug (uses null)
        // When topicSlug is null and conversation has stored topic, it should use stored topic
        $topics->shouldReceive('get')->with('health')->andReturn([
            'allowed_tools' => ['retrieve_context'],
            'default_collection' => 'health',
            'prompt_base_slug' => 'base.persona',
            'prompt_classifier_slug' => 'classifier.intent',
        ])->zeroOrMoreTimes();

        $conversation = new ChatConversation;
        $conversation->id = 1;
        $conversation->context = ['initial_topic' => 'health'];

        $mockHistory = $this->createMock(ConversationHistoryService::class);
        $mockHistory->method('resolveConversation')->willReturn($conversation);
        $mockHistory->method('recentMessages')->willReturn([]);
        $mockHistory->method('merge')->willReturnArgument(0);

        $mockProvider = $this->createMock(ChatProviderInterface::class);
        $mockProvider->method('complete')->willReturn([
            'choices' => [['message' => ['content' => 'test response']]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 20, 'total_tokens' => 30],
        ]);
        $mockRetriever = $this->createMock(RagRetrieverInterface::class);
        $mockRetriever->method('retrieve')->willReturn([]);
        $intentParser = new IntentParser;
        $llmClassifier = $this->createMock(LLMClassifier::class);
        $llmClassifier->method('classify')->willReturn(['intent' => 'chat', 'collection' => 'health', 'query' => null, 'confidence' => 0.9, 'reasoning' => '', 'suggested_tools' => [], 'extracted_params' => []]);
        $promptBuilder = new PromptBuilder($mockRetriever, new \App\Modules\Chat\Repositories\PromptRepository(300));
        $domainRegistry = new DomainRegistry;

        $service = new ChatQueryService(
            $mockProvider,
            $intentParser,
            $llmClassifier,
            $promptBuilder,
            $mockRetriever,
            $mockHistory,
            $registry,
            $topics,
            $domainRegistry
        );

        // completeWithCollection doesn't accept topicSlug parameter (uses null)
        // When topicSlug is null, enforceTopicPersistence should allow it (uses stored topic)
        $response = $service->completeWithCollection(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            collectionName: 'health',
            topK: 5,
            conversationId: '1',
            userId: 'test-user'
        );

        // Should succeed since topicSlug is null and stored topic is used
        $this->assertEquals(200, $response->getStatusCode());
    }
}
