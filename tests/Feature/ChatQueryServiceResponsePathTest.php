<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\ConversationRepositoryInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Models\ChatConversation;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Services\ChatQueryService;
use App\Modules\Chat\Services\ConversationHistoryService;
use App\Modules\Chat\Services\IntentParser;
use App\Modules\Chat\Services\PromptBuilder;
use App\Modules\Chat\Tools\ToolRegistry;
use Tests\TestCase;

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
    protected ChatProviderInterface $mockProvider;
    protected ConversationRepositoryInterface $mockRepo;
    protected ConversationHistoryService $history;
    protected ToolRegistry $toolRegistry;
    protected ChatQueryService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mockRepo = $this->createMock(ConversationRepositoryInterface::class);
        $this->mockProvider = $this->createMock(ChatProviderInterface::class);

        $intentParser = new IntentParser();
        $retriever = $this->createMock(RagRetrieverInterface::class);
        $promptBuilder = new PromptBuilder($retriever);

        $conversation = new ChatConversation();
        $conversation->id = 1;
        $conversation->user_id = 'test-user';

        $this->mockRepo->method('resolveConversation')->willReturn($conversation);
        $this->mockRepo->method('recentMessages')->willReturn([]);

        $this->history = new ConversationHistoryService($this->mockRepo);
        $this->toolRegistry = new ToolRegistry();

        $this->service = new ChatQueryService(
            $this->mockProvider,
            $intentParser,
            $promptBuilder,
            $retriever,
            $this->history,
            $this->toolRegistry
        );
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

    public function test_completeWithTools_strips_monologue_via_formatResponse(): void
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

    public function test_complete_strips_monologue_via_formatResponse(): void
    {
        $cotContent = "**think: this is internal** Clean answer";

        $this->mockProvider->expects($this->once())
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

    public function test_completeWithCollection_no_query_strips_monologue(): void
    {
        $cotContent = "Reasoning about the answer. The reasoning is internal.";

        $this->mockProvider->expects($this->once())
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

    public function test_completeWithCollection_with_context_strips_monologue(): void
    {
        $cotContent = "Thinking... Step 1 complete. Phase 2 done. Round 3 final.";

        $retriever = $this->createMock(RagRetrieverInterface::class);
        $retriever->method('retrieve')->willReturn([
            ['content' => 'Context chunk 1'],
            ['content' => 'Context chunk 2'],
        ]);

        $promptBuilder = new PromptBuilder($retriever);
        $repo = $this->createMock(ConversationRepositoryInterface::class);
        $repo->method('resolveConversation')->willReturn(new ChatConversation());
        $repo->method('recentMessages')->willReturn([]);
        $history = new ConversationHistoryService($repo);

        $service = new ChatQueryService(
            $this->mockProvider,
            new IntentParser(),
            $promptBuilder,
            $retriever,
            $history,
            new ToolRegistry()
        );

        $this->mockProvider->expects($this->once())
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

    public function test_completeWithToolsStreaming_strips_monologue_and_removes_thinking_status(): void
    {
        $cotContent = "Internal monologue: step 1, phase 2. Final answer here.";

        $callCount = 0;
        $this->mockProvider->expects($this->exactly(2))
            ->method('completeWithTools')
            ->willReturnCallback(function () use (&$callCount, $cotContent) {
                $callCount++;
                if ($callCount === 1) {
                    return $this->cotToolResponse('', [
                        ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'test_tool', 'arguments' => '{}']]
                    ]);
                }
                return $this->cotResponse($cotContent);
            });

        $this->toolRegistry->register('test_tool', fn(array $args) => ['ok' => true], [
            'description' => 'Test tool',
            'parameters' => ['type' => 'object', 'properties' => []],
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

        $statusSteps = array_column($statusEvents, 'data');
        $thinkingStep = array_filter($statusSteps, fn($d) => ($d['step'] ?? '') === 'thinking');
        $this->assertEmpty($thinkingStep, 'thinking status event (loading dots) must be removed');
    }

    public function test_completeStream_strips_monologue_and_removes_thinking_status(): void
    {
        $cotContent = "Monologue: internal thinking. The actual answer.";

        $this->mockProvider->expects($this->once())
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

        $statusSteps = array_column($statusEvents, 'data');
        $thinkingStep = array_filter($statusSteps, fn($d) => ($d['step'] ?? '') === 'thinking');
        $this->assertEmpty($thinkingStep, 'thinking status event (loading dots) must be removed');
    }

    public function test_formatResponse_strips_monologue_with_tool_calls(): void
    {
        $reflection = new \ReflectionClass($this->service);
        $method = $reflection->getMethod('formatResponse');
        $method->setAccessible(true);

        $cotContent = "Reasoning: step 1. Answer: done.";

        $rawResponse = $this->cotResponse($cotContent);
        $rawResponse['choices'][0]['message']['tool_calls'] = [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'test', 'arguments' => '{}']]
        ];

        $response = $method->invoke($this->service, $rawResponse, 'test-model', 1, [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'test', 'arguments' => '{}'], 'result' => ['ok' => true]]
        ]);

        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getContent(), true);
        $assistantContent = $data['data']['choices'][0]['message']['content'];
        $this->assertStringNotContainsString('Reasoning', $assistantContent);
        $this->assertStringNotContainsString('step 1', $assistantContent);
    }
}
