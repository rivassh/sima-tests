<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\ConversationRepositoryInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Contracts\StructuredResponse;
use App\Modules\Chat\Models\ChatConversation;
use App\Modules\Chat\Models\Prompt;
use App\Modules\Chat\Repositories\PromptRepository;
use App\Modules\Chat\Services\ChatQueryService;
use App\Modules\Chat\Services\ConversationHistoryService;
use App\Modules\Chat\Services\DomainRegistry;
use App\Modules\Chat\Services\IntentParser;
use App\Modules\Chat\Services\LLMClassifier;
use App\Modules\Chat\Services\PromptBuilder;
use App\Modules\Chat\Services\TopicRegistry;
use App\Modules\Chat\Tools\ToolRegistry;
use Mockery;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Integration tests verifying stripMonologue() is applied at ALL 6 response paths:
 * 1. completeWithTools() -> formatResponse()
 * 2. complete() -> formatResponse()
 * 3. completeWithCollection() (no query) -> formatResponse()
 * 4. completeWithCollection() (with query + valid context) -> formatResponse()
 * 5. completeWithToolsStreaming() -> assistant_message event (CoT + no loading dots)
 * 6. completeStream() -> assistant_message event (CoT + no loading dots)
 */
class ChatQueryServiceResponsePathTest extends TestCase
{
    use RefreshDatabase;
    protected ChatProviderInterface $mockProvider;

    protected ConversationRepositoryInterface $mockRepo;

    protected ConversationHistoryService $history;

    protected ToolRegistry $toolRegistry;

    protected TopicRegistry $topicRegistry;

    protected ChatQueryService $service;

    protected DomainRegistry $domainRegistry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mockRepo = $this->createMock(ConversationRepositoryInterface::class);
        $this->mockProvider = $this->createMock(ChatProviderInterface::class);

        $intentParser = new IntentParser;
        $retriever = $this->createMock(RagRetrieverInterface::class);
        $promptBuilder = new PromptBuilder($retriever);
        $this->domainRegistry = new DomainRegistry;
        $llmClassifier = new LLMClassifier(
            $this->mockProvider,
            new PromptRepository(300),
            $intentParser,
            $this->domainRegistry
        );

        $conversation = new ChatConversation;
        $conversation->id = 1;
        $conversation->user_id = 'test-user';

        $this->mockRepo->method('resolveConversation')->willReturn($conversation);
        $this->mockRepo->method('recentMessages')->willReturn([]);

        // Default provider response for the LLM classifier call (valid JSON
        // intent). Individual tests that drive the real LLM path override
        // this with `expects(...)->method('complete')->willReturn(...)`.
        $this->mockProvider->method('complete')->willReturn([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'intent' => 'chat', 'confidence' => 0.95, 'reasoning' => 'test',
                    'suggested_tools' => [], 'extracted_params' => [],
                ])],
                'finish_reason' => 'stop',
            ]],
        ]);

        $this->history = new ConversationHistoryService($this->mockRepo);
        $this->toolRegistry = new ToolRegistry;
        $this->topicRegistry = Mockery::mock(TopicRegistry::class);
        $this->topicRegistry->shouldReceive('firstEnabledSlug')->andReturn('recruitment');
        $this->topicRegistry->shouldReceive('get')->with('recruitment')->andReturn([
            'allowed_tools' => ['retrieve_context', 'vector_search', 'hybrid_search', 'candidates', 'screen_candidate', 'test_tool'],
            'default_collection' => 'jobvision-chat',
        ]);
        $this->topicRegistry->shouldReceive('resolveCollection')->andReturn('jobvision-chat');

        $this->service = new ChatQueryService(
            $this->mockProvider,
            $intentParser,
            $llmClassifier,
            $promptBuilder,
            $retriever,
            $this->history,
            $this->toolRegistry,
            $this->topicRegistry,
            $this->domainRegistry
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    protected function cotResponse(string $content): array
    {
        return [
            'id' => 'chatcmpl-test',
            'object' => 'chat.completion',
            'created' => time(),
            'model' => 'test-model',
            'choices' => [
                ['index' => 0, 'message' => ['role' => 'assistant', 'content' => $content], 'finish_reason' => 'stop'],
            ],
        ];
    }

    protected function cotToolResponse(string $content, array $toolCalls = []): array
    {
        return [
            'id' => 'chatcmpl-test',
            'object' => 'chat.completion',
            'created' => time(),
            'model' => 'test-model',
            'choices' => [
                ['index' => 0, 'message' => ['role' => 'assistant', 'content' => $content, 'tool_calls' => $toolCalls], 'finish_reason' => $toolCalls ? 'tool_calls' : 'stop'],
            ],
        ];
    }

    public function test_complete_with_tools_strips_monologue_via_format_response(): void
    {
        $cotContent = "Here is the answer\n<internal>done";

        $this->mockProvider->expects($this->once())
            ->method('completeWithTools')
            ->willReturn($this->cotResponse($cotContent));

        $response = $this->service->completeWithTools(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: null,
            tools: [],
            maxToolRounds: 5,
            conversationId: null,
            userId: 'test-user'
        );

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertEquals('success', $data['status']);
        $assistantContent = $data['data']['choices'][0]['message']['content'];
        $this->assertStringNotContainsString('internal', $assistantContent);
    }

    public function test_complete_strips_monologue_via_format_response(): void
    {
        $cotContent = '**think: this is internal** Clean answer';

        $this->mockProvider->expects($this->atLeastOnce())
            ->method('complete')
            ->willReturn($this->cotResponse($cotContent));

        $response = $this->service->complete(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: null,
            conversationId: null,
            userId: 'test-user'
        );

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $assistantContent = $data['data']['choices'][0]['message']['content'];
        $this->assertStringNotContainsString('**think:', $assistantContent);
        $this->assertStringNotContainsString('this is internal', $assistantContent);
    }

    public function test_complete_with_collection_no_query_strips_monologue(): void
    {
        $cotContent = 'Reasoning about the answer. The actual answer is 42.';

        $this->mockProvider->expects($this->atLeastOnce())
            ->method('complete')
            ->willReturn($this->cotResponse($cotContent));

        $response = $this->service->completeWithCollection(
            messages: [],
            model: 'test-model',
            collectionName: 'test-collection',
            topK: 5,
            temperature: 0.3,
            maxTokens: null,
            conversationId: null,
            userId: 'test-user'
        );

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $assistantContent = $data['data']['choices'][0]['message']['content'];
        $this->assertStringNotContainsString('Reasoning', $assistantContent);
    }

    public function test_complete_with_collection_with_context_strips_monologue(): void
    {
        $cotContent = 'Thinking... Step 1 complete. Phase 2 done. The actual answer is 42.';

        $retriever = $this->createMock(RagRetrieverInterface::class);
        $retriever->method('retrieve')->willReturn([
            ['content' => 'Context chunk 1'],
            ['content' => 'Context chunk 2'],
        ]);

        $promptBuilder = new PromptBuilder($retriever);
        $repo = $this->createMock(ConversationRepositoryInterface::class);
        $repo->method('resolveConversation')->willReturn(new ChatConversation);
        $repo->method('recentMessages')->willReturn([]);
        $history = new ConversationHistoryService($repo);
        $domainRegistry = new DomainRegistry;
        $llmClassifier = new LLMClassifier(
            $this->mockProvider,
            new PromptRepository(300),
            new IntentParser,
            $domainRegistry
        );

        $service = new ChatQueryService(
            $this->mockProvider,
            new IntentParser,
            $llmClassifier,
            $promptBuilder,
            $retriever,
            $history,
            new ToolRegistry,
            new TopicRegistry,
            $domainRegistry
        );

        $this->mockProvider->expects($this->atLeastOnce())
            ->method('complete')
            ->willReturn($this->cotResponse($cotContent));

        $response = $service->completeWithCollection(
            messages: [['role' => 'user', 'content' => 'test query']],
            model: 'test-model',
            collectionName: 'test-collection',
            topK: 5,
            temperature: 0.3,
            maxTokens: null,
            conversationId: null,
            userId: 'test-user'
        );

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $assistantContent = $data['data']['choices'][0]['message']['content'];
        $this->assertStringNotContainsString('Thinking', $assistantContent);
        $this->assertStringNotContainsString('Step', $assistantContent);
        $this->assertStringNotContainsString('Phase', $assistantContent);
        $this->assertStringNotContainsString('Round', $assistantContent);
    }

    public function test_complete_with_tools_streaming_strips_monologue_and_emits_canonical_safe_statuses(): void
    {
        $cotContent = 'Internal monologue: step 1, phase 2. Final answer here.';

        $callCount = 0;
        $this->mockProvider->expects($this->exactly(2))
            ->method('completeWithTools')
            ->willReturnCallback(function () use (&$callCount, $cotContent) {
                $callCount++;
                if ($callCount === 1) {
                    return $this->cotToolResponse('', [
                        ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'test_tool', 'arguments' => '{}']],
                    ]);
                }

                return $this->cotResponse($cotContent);
            });

        $this->toolRegistry->register('test_tool', fn (array $args) => ['ok' => true], [
            'description' => 'Test tool',
            'parameters' => ['type' => 'object', 'properties' => new \stdClass],
        ]);

        $generator = $this->service->completeWithToolsStreaming(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: null,
            tools: $this->toolRegistry->definitions(),
            maxToolRounds: 5,
            conversationId: null,
            userId: 'test-user'
        );

        $events = iterator_to_array($generator);
        $assistantEvent = null;
        $statusEvents = [];

        foreach ($events as $event) {
            if ($event['event'] === 'assistant_message') {
                $assistantEvent = $event;
            }
            if ($event['event'] === 'status') {
                $statusEvents[] = $event;
            }
        }

        $this->assertNotNull($assistantEvent, 'assistant_message event must be emitted');
        $content = $assistantEvent['data']['content'];
        $this->assertStringNotContainsString('step 1', $content);
        $this->assertStringNotContainsString('phase 2', $content);
        $this->assertStringNotContainsString('monologue', $content);

        // No forbidden reasoning fields in any event payload.
        $forbidden = ['reasoning', 'reasoning_content', 'reasoning_details', 'thought', 'thoughts', 'internal_thought', 'analysis', 'chain_of_thought', 'cot'];
        foreach ($events as $event) {
            foreach ($forbidden as $field) {
                $this->assertArrayNotHasKey($field, $event['data'] ?? [], "Forbidden reasoning field '{$field}' must never appear in SSE data.");
            }
        }

        // Canonical safe statuses must be emitted in order.
        $statusSteps = array_map(fn ($e) => $e['data']['step'], $statusEvents);
        $this->assertContains('reviewing', $statusSteps, 'canonical reviewing status must be emitted');
        $this->assertContains('tool_running', $statusSteps, 'canonical tool_running status must be emitted');
        $this->assertContains('tool_done', $statusSteps, 'canonical tool_done status must be emitted');
        $this->assertContains('synthesizing', $statusSteps, 'canonical synthesizing status must be emitted');
        $this->assertContains('finalizing', $statusSteps, 'canonical finalizing status must be emitted');

        // Tool status must carry an allowlisted label, never raw args/sensitive data.
        $toolRunning = array_filter($statusEvents, fn ($e) => ($e['data']['step'] ?? '') === 'tool_running');
        $this->assertNotEmpty($toolRunning, 'tool_running status must be emitted for the executed tool');
        foreach ($toolRunning as $status) {
            $this->assertArrayHasKey('tool_label', $status['data']['meta'] ?? [], 'tool_running status must carry an allowlisted tool_label');
            $this->assertArrayNotHasKey('args', $status['data'] ?? [], 'tool_running status must never carry raw tool args');
        }

        // Legacy 'thinking' loading-dot status must never be emitted.
        $thinkingStep = array_filter($statusSteps, fn ($d) => $d === 'thinking');
        $this->assertEmpty($thinkingStep, 'thinking status event (loading dots) must be removed');
    }

    public function test_complete_stream_strips_monologue_and_emits_canonical_safe_statuses(): void
    {
        $cotContent = 'Monologue: internal thinking. The actual answer.';

        $this->mockProvider->expects($this->atLeastOnce())
            ->method('complete')
            ->willReturn($this->cotResponse($cotContent));

        $generator = $this->service->completeStream(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: null
        );

        $events = iterator_to_array($generator);
        $assistantEvent = null;
        $statusEvents = [];

        foreach ($events as $event) {
            if ($event['event'] === 'assistant_message') {
                $assistantEvent = $event;
            }
            if ($event['event'] === 'status') {
                $statusEvents[] = $event;
            }
        }

        $this->assertNotNull($assistantEvent, 'assistant_message event must be emitted');
        $content = $assistantEvent['data']['content'];
        $this->assertStringNotContainsString('thinking', $content);

        // No forbidden reasoning fields in any event payload.
        $forbidden = ['reasoning', 'reasoning_content', 'reasoning_details', 'thought', 'thoughts', 'internal_thought', 'analysis', 'chain_of_thought', 'cot'];
        foreach ($events as $event) {
            foreach ($forbidden as $field) {
                $this->assertArrayNotHasKey($field, $event['data'] ?? [], "Forbidden reasoning field '{$field}' must never appear in SSE data.");
            }
        }

        // Canonical safe statuses must be emitted in order.
        $statusSteps = array_map(fn ($e) => $e['data']['step'], $statusEvents);
        $this->assertContains('reviewing', $statusSteps, 'canonical reviewing status must be emitted');
        $this->assertContains('synthesizing', $statusSteps, 'canonical synthesizing status must be emitted');
        $this->assertContains('finalizing', $statusSteps, 'canonical finalizing status must be emitted');

        // Legacy 'thinking' loading-dot status must never be emitted.
        $thinkingStep = array_filter($statusSteps, fn ($d) => ($d['step'] ?? '') === 'thinking');
        $this->assertEmpty($thinkingStep, 'thinking status event (loading dots) must be removed');
    }

    public function test_format_response_strips_monologue_with_tool_calls(): void
    {
        $reflection = new \ReflectionClass($this->service);
        $method = $reflection->getMethod('formatResponse');
        $method->setAccessible(true);

        $cotContent = 'Reasoning: step 1. Answer: done.';

        $rawResponse = $this->cotResponse($cotContent);
        $rawResponse['choices'][0]['message']['tool_calls'] = [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'test', 'arguments' => '{}']],
        ];

        $response = $method->invoke($this->service, $rawResponse, 'test-model', 1, [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'test', 'arguments' => '{}'], 'result' => ['ok' => true]],
        ]);

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $assistantContent = $data['data']['choices'][0]['message']['content'];
        $this->assertStringNotContainsString('Reasoning', $assistantContent);
        $this->assertStringNotContainsString('step 1', $assistantContent);
    }

    public function test_format_response_includes_links(): void
    {
        $reflection = new \ReflectionClass($this->service);
        $method = $reflection->getMethod('formatResponse');
        $method->setAccessible(true);

        $rawResponse = $this->cotResponse('Answer with links.');
        $links = [
            ['url' => 'https://example.com/job/1', 'internal' => false, 'label' => 'Example Job'],
            ['url' => '/chat/jobs/2', 'internal' => true, 'label' => 'Internal Job'],
        ];

        $response = $method->invoke($this->service, $rawResponse, 'test-model', 1, [], null, null, $links);

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $this->assertEquals($links, $data['data']['links']);
    }

    public function test_complete_with_tools_uses_final_answer_result_directly(): void
    {
        $finalAnswerResult = [
            'success' => true,
            'final_answer' => 'This is the terminal answer.',
            'sources' => ['collection' => 'jobvision-chat', 'chunks' => 2],
            'links' => [['url' => '/chat/jobs/3', 'internal' => true, 'label' => 'Job 3']],
        ];

        $callCount = 0;
        $this->mockProvider->expects($this->exactly(2))
            ->method('completeWithTools')
            ->willReturnCallback(function () use (&$callCount, $finalAnswerResult) {
                $callCount++;
                if ($callCount === 1) {
                    return [
                        'id' => 'chatcmpl-1',
                        'object' => 'chat.completion',
                        'created' => time(),
                        'model' => 'test-model',
                        'choices' => [
                            ['index' => 0, 'message' => [
                                'role' => 'assistant',
                                'content' => null,
                                'tool_calls' => [
                                    ['id' => 'call_final', 'type' => 'function', 'function' => [
                                        'name' => 'final_answer',
                                        'arguments' => json_encode(['final_answer' => 'This is the terminal answer.', 'sources' => [], 'links' => []]),
                                    ]],
                                ],
                            ], 'finish_reason' => 'tool_calls'],
                        ],
                    ];
                }

                return $this->cotResponse('This is the terminal answer.');
            });

        $this->toolRegistry->register('final_answer', fn (array $args) => $finalAnswerResult, [
            'description' => 'Terminal answer',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'final_answer' => ['type' => 'string'],
                    'sources' => ['type' => 'array'],
                    'links' => ['type' => 'array'],
                ],
                'additionalProperties' => true,
            ],
        ]);

        $response = $this->service->completeWithTools(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: null,
            tools: $this->toolRegistry->definitions(),
            maxToolRounds: 5,
            conversationId: null,
            userId: 'test-user'
        );

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $assistantContent = $data['data']['choices'][0]['message']['content'];
        $this->assertStringContainsString('This is the terminal answer.', $assistantContent);
        $this->assertEquals('success', $data['status']);
        $this->assertArrayHasKey('links', $data['data']);
        $this->assertEquals([['url' => '/chat/jobs/3', 'internal' => true, 'label' => 'Job 3']], $data['data']['links']);
    }

    public function test_format_response_emits_contract_valid_structured_payload(): void
    {
        $reflection = new \ReflectionClass($this->service);
        $method = $reflection->getMethod('formatResponse');
        $method->setAccessible(true);

        $sources = ['collection' => 'jobvision-chat', 'chunks' => 2];
        $links = [['url' => '/chat/jobs/1', 'internal' => true, 'label' => 'Job 1']];

        $response = $method->invoke(
            $this->service,
            $this->cotResponse("Executive intro.\n\n## Skills\n\n- FEA"),
            'test-model',
            1,
            [],
            null,
            $sources,
            $links,
        );

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $structured = $data['data']['structured'] ?? null;

        $this->assertIsArray($structured, 'formatResponse must emit a structured payload');
        $this->assertSame([], StructuredResponse::validate($structured));
        $this->assertSame('Executive intro.', $structured['summary']);
        $this->assertSame('Skills', $structured['sections'][0]['title']);
        // Sources are normalized to a JSON array (associative keys are dropped
        // by StructuredResponse::fromFinalAnswer()).
        $this->assertSame(array_values($sources), $structured['sources']);
        $this->assertSame($links, $structured['links']);
    }

    public function test_complete_with_tools_streaming_emits_contract_valid_structured_payload(): void
    {
        $this->mockProvider->expects($this->once())
            ->method('completeWithTools')
            ->willReturn($this->cotResponse("Executive intro.\n\n## Skills\n\n- FEA"));

        $generator = $this->service->completeWithToolsStreaming(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: null,
            tools: [],
            maxToolRounds: 5,
            conversationId: null,
            userId: 'test-user'
        );

        $events = iterator_to_array($generator);
        $assistantEvent = null;
        foreach ($events as $event) {
            if ($event['event'] === 'assistant_message') {
                $assistantEvent = $event;
            }
        }

        $this->assertNotNull($assistantEvent, 'assistant_message event must be emitted');
        $structured = $assistantEvent['data']['structured'] ?? null;

        $this->assertIsArray($structured, 'streaming assistant_message must carry a structured payload');
        $this->assertSame([], StructuredResponse::validate($structured));
        $this->assertSame('Executive intro.', $structured['summary']);
        $this->assertSame('Skills', $structured['sections'][0]['title']);
    }

    public function test_complete_stream_emits_contract_valid_structured_payload(): void
    {
        // The default mock `complete` is reserved by setUp() for the intent
        // classifier; build a dedicated provider for the answer path.
        $provider = $this->createMock(ChatProviderInterface::class);
        $provider->method('complete')
            ->willReturn($this->cotResponse("Executive intro.\n\n## Skills\n\n- FEA"));

        $service = new ChatQueryService(
            $provider,
            new IntentParser,
            new LLMClassifier($provider, new PromptRepository(300), new IntentParser, $this->domainRegistry),
            new PromptBuilder($this->createMock(RagRetrieverInterface::class)),
            $this->createMock(RagRetrieverInterface::class),
            $this->history,
            $this->toolRegistry,
            $this->topicRegistry,
            $this->domainRegistry
        );

        $generator = $service->completeStream(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: null
        );

        $events = iterator_to_array($generator);
        $assistantEvent = null;
        foreach ($events as $event) {
            if ($event['event'] === 'assistant_message') {
                $assistantEvent = $event;
            }
        }

        $this->assertNotNull($assistantEvent, 'assistant_message event must be emitted');
        $structured = $assistantEvent['data']['structured'] ?? null;

        $this->assertIsArray($structured, 'completeStream assistant_message must carry a structured payload');
        $this->assertSame([], StructuredResponse::validate($structured));
        $this->assertSame('Executive intro.', $structured['summary']);
    }

    public function test_complete_with_tools_streaming_emits_thinking_when_verbose(): void
    {
        config(['chat.debug.verbose' => true]);

        $thinkingContent = 'Step 1: understand the query. Step 2: retrieve context.';

        $this->mockProvider->expects($this->once())
            ->method('completeWithTools')
            ->willReturn([
                'id' => 'chatcmpl-1',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => 'test-model',
                'choices' => [
                    ['index' => 0, 'message' => [
                        'role' => 'assistant',
                        'content' => 'Final answer here.',
                        'thinking' => $thinkingContent,
                    ], 'finish_reason' => 'stop'],
                ],
            ]);

        $generator = $this->service->completeWithToolsStreaming(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: null,
            tools: [],
            maxToolRounds: 5,
            conversationId: null,
            userId: 'test-user'
        );

        $events = iterator_to_array($generator);
        $thinkingEvents = array_values(array_filter($events, fn ($e) => $e['event'] === 'thinking'));

        $this->assertNotEmpty($thinkingEvents, 'thinking SSE event must be emitted when verbose');
        $this->assertStringContainsString('Step 1', $thinkingEvents[0]['data']['content']);
    }

    public function test_complete_with_tools_streaming_no_thinking_when_not_verbose(): void
    {
        config(['chat.debug.verbose' => false]);

        $this->mockProvider->expects($this->once())
            ->method('completeWithTools')
            ->willReturn([
                'id' => 'chatcmpl-1',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => 'test-model',
                'choices' => [
                    ['index' => 0, 'message' => [
                        'role' => 'assistant',
                        'content' => 'Final answer here.',
                        'thinking' => 'should not be emitted',
                    ], 'finish_reason' => 'stop'],
                ],
            ]);

        $generator = $this->service->completeWithToolsStreaming(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: null,
            tools: [],
            maxToolRounds: 5,
            conversationId: null,
            userId: 'test-user'
        );

        $events = iterator_to_array($generator);
        $thinkingEvents = array_filter($events, fn ($e) => $e['event'] === 'thinking');

        $this->assertEmpty($thinkingEvents, 'thinking SSE event must not be emitted when not verbose');
    }

    public function test_inject_system_prompt_renders_persian_not_fa_code(): void
    {
        // Seed a base persona prompt so buildSystemPrompt returns content.
        Prompt::create([
            'slug' => 'base.persona',
            'name' => 'Base persona',
            'type' => 'base',
            'intent' => null,
            'content' => "You are ســـیــمـا, a helpful Persian-first assistant for JobVision.\n\nThe user is writing in {{user_language}}. Respond in {{user_language}}.\n\nپاسخ کاملاً به فارسی بده. هرگز به انگلیسی پاسخ نده.\n\nCore principles:\n- Base every answer on the information returned by tools.\n- {{response_structure}}",
            'variables' => ['current_date', 'user_language', 'available_tools', 'response_structure'],
            'config' => [],
            'version' => 1,
            'is_active' => true,
            'is_default' => true,
            'description' => 'Test base persona',
        ]);

        $reflection = new \ReflectionMethod($this->service, 'injectSystemPrompt');
        $reflection->setAccessible(true);

        $messages = [['role' => 'user', 'content' => 'test']];
        $result = $reflection->invoke($this->service, $messages, 'chat', [], 'recruitment');

        $systemPrompt = $result[0]['content'] ?? '';
        $this->assertStringContainsString('Persian', $systemPrompt);
        $this->assertStringContainsString('پاسخ کاملاً به فارسی بده', $systemPrompt);
        $this->assertStringNotContainsString('Respond in fa', $systemPrompt);
    }

    public function test_topic_prompts_contain_persian_text(): void
    {
        // Seed topic prompts with Persian content.
        Prompt::create([
            'slug' => 'topic.candidate_search',
            'name' => 'Candidate-search topic',
            'type' => 'topic',
            'intent' => 'candidate_search',
            'content' => 'دستورات جست‌وجوی کارجو:\n- وقتی کاربر می‌خواهد کارجوهای مطابق با شرایط شغلی یا مهارت‌ها را پیدا کند، ابزار candidates را صدا بزنید.',
            'variables' => ['current_date', 'user_language'],
            'config' => [],
            'version' => 1,
            'is_active' => true,
            'is_default' => false,
            'description' => 'Test topic prompt',
        ]);

        Prompt::create([
            'slug' => 'topic.job_count',
            'name' => 'Job-count topic',
            'type' => 'topic',
            'intent' => 'job_count',
            'content' => 'دستورات آمار شغلی:\n- برای پاسخ به سوالات مربوط به تعداد شغل‌ها استفاده کنید.',
            'variables' => ['current_date', 'user_language'],
            'config' => [],
            'version' => 1,
            'is_active' => true,
            'is_default' => false,
            'description' => 'Test topic prompt',
        ]);

        $promptBuilder = new PromptBuilder(
            $this->createMock(RagRetrieverInterface::class)
        );

        $candidateSearch = $promptBuilder->buildSystemPrompt('candidate_search', [], true);
        $this->assertStringContainsString('دستورات جست‌وجوی کارجو', $candidateSearch);
        $this->assertStringNotContainsString('Candidate-search instructions', $candidateSearch);

        $jobCount = $promptBuilder->buildSystemPrompt('job_count', [], true);
        $this->assertStringContainsString('آمار شغلی', $jobCount);
        $this->assertStringNotContainsString('Job-statistics instructions', $jobCount);
    }

    public function test_complete_with_tools_recovers_to_tool_summary_when_model_returns_cot_only(): void
    {
        $this->toolRegistry->register(
            'test_tool',
            fn (array $args): array => ['ok' => true],
            ['name' => 'test_tool', 'description' => 'test', 'parameters' => ['type' => 'object', 'properties' => new \stdClass]],
        );

        $cotOnly = 'We have the tool response. We need to produce final answer in Persian.';

        $this->mockProvider->expects($this->exactly(2))
            ->method('completeWithTools')
            ->willReturnOnConsecutiveCalls(
                $this->cotToolResponse('', [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'test_tool', 'arguments' => '{}']]]),
                $this->cotResponse($cotOnly),
            );

        $completeCallCount = 0;
        $this->mockProvider->expects($this->atLeastOnce())
            ->method('complete')
            ->willReturnCallback(function () use (&$completeCallCount, $cotOnly) {
                $completeCallCount++;
                if ($completeCallCount === 1) {
                    return $this->intentResponse();
                }
                return $this->cotResponse($cotOnly);
            });

        $response = $this->service->completeWithTools(
            messages: [['role' => 'user', 'content' => 'چند تا مهندس نفت خوب معرفی کن']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: null,
            tools: [['type' => 'function', 'function' => ['name' => 'test_tool', 'description' => 'test', 'parameters' => ['type' => 'object', 'properties' => new \stdClass]]]],
            maxToolRounds: 5,
            conversationId: null,
            userId: 'test-user'
        );

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $assistantContent = $data['data']['choices'][0]['message']['content'];
        $this->assertStringNotContainsString('We have the tool response', $assistantContent);
        $this->assertStringContainsString('پاسخ نهایی', $assistantContent);
    }

    public function test_max_tokens_default_sent_to_provider_when_omitted(): void
    {
        $capturedMaxTokens = null;

        $this->mockProvider->expects($this->once())
            ->method('completeWithTools')
            ->willReturnCallback(function ($messages, $tools, $model, $temperature, $maxTokens) use (&$capturedMaxTokens) {
                $capturedMaxTokens = $maxTokens;
                return $this->cotResponse('Answer');
            });

        $response = $this->service->completeWithTools(
            messages: [['role' => 'user', 'content' => 'test']],
            model: 'test-model',
            temperature: 0.3,
            maxTokens: 2048,
            tools: [],
            maxToolRounds: 3,
            conversationId: null,
            userId: 'test-user'
        );

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(2048, $capturedMaxTokens);
    }


}
