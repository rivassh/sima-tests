<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Tools\SearchNetTool;
use Tests\TestCase;

/**
 * SearchNetTool Feature Tests (TASK-202)
 *
 * Verifies that SearchNetTool makes a single-shot LLM call via
 * ChatProviderInterface::complete() (no tools, no recursion) and
 * labels results as external/unverified.
 */
class SearchNetToolTest extends TestCase
{
    public function test_tool_implements_tool_interface(): void
    {
        $mockProvider = $this->createMock(ChatProviderInterface::class);
        $tool = new SearchNetTool($mockProvider);

        $this->assertInstanceOf(\App\Modules\Chat\Contracts\ToolInterface::class, $tool);
    }

    public function test_tool_name_is_search_net(): void
    {
        $mockProvider = $this->createMock(ChatProviderInterface::class);
        $tool = new SearchNetTool($mockProvider);

        $this->assertSame('search_net', $tool->name());
    }

    public function test_tool_is_read_only(): void
    {
        $mockProvider = $this->createMock(ChatProviderInterface::class);
        $tool = new SearchNetTool($mockProvider);

        $this->assertFalse($tool->isWrite());
    }

    public function test_tool_definition_has_schema(): void
    {
        $mockProvider = $this->createMock(ChatProviderInterface::class);
        $tool = new SearchNetTool($mockProvider);
        $schema = $tool->schema();

        $this->assertArrayHasKey('type', $schema);
        $this->assertSame('object', $schema['type']);
        $this->assertArrayHasKey('properties', $schema);
        $this->assertArrayHasKey('query', $schema['properties']);
    }

    public function test_execute_calls_complete_not_complete_with_tools(): void
    {
        $mockProvider = $this->createMock(ChatProviderInterface::class);

        $calledMethods = [];
        $mockProvider->method('complete')
            ->willReturnCallback(function () use (&$calledMethods) {
                $calledMethods[] = 'complete';
                return [
                    'id' => 'chatcmpl-test',
                    'object' => 'chat.completion',
                    'created' => time(),
                    'model' => 'test-model',
                    'choices' => [
                        ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'External search results for Tehran'], 'finish_reason' => 'stop'],
                    ],
                ];
            });

        $mockProvider->method('completeWithTools')
            ->willReturnCallback(function () use (&$calledMethods) {
                $calledMethods[] = 'completeWithTools';
                return [];
            });

        $tool = new SearchNetTool($mockProvider);
        $result = $tool->execute(['query' => 'Tehran weather']);

        $this->assertContains('complete', $calledMethods, 'complete() should be called (single-shot)');
        $this->assertNotContains('completeWithTools', $calledMethods, 'completeWithTools() should NOT be called');
        $this->assertArrayHasKey('external_unverified', $result);
        $this->assertSame('External search results for Tehran', $result['external_unverified']);
    }

    public function test_execute_returns_external_unverified_label(): void
    {
        $mockProvider = $this->createMock(ChatProviderInterface::class);

        $mockProvider->method('complete')
            ->willReturn([
                'id' => 'chatcmpl-test',
                'object' => 'chat.completion',
                'created' => time(),
                'model' => 'test-model',
                'choices' => [
                    ['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Search result content'], 'finish_reason' => 'stop'],
                ],
            ]);

        $tool = new SearchNetTool($mockProvider);
        $result = $tool->execute(['query' => 'test query']);

        $this->assertArrayHasKey('external_unverified', $result);
        $this->assertIsString($result['external_unverified']);
        $this->assertSame('external/unverified', $result['source']);
    }

    public function test_execute_returns_empty_when_no_llm_response(): void
    {
        $mockProvider = $this->createMock(ChatProviderInterface::class);

        $mockProvider->method('complete')
            ->willReturn([]);

        $tool = new SearchNetTool($mockProvider);
        $result = $tool->execute(['query' => 'test']);

        $this->assertArrayHasKey('external_unverified', $result);
        $this->assertSame('', $result['external_unverified']);
    }
}
