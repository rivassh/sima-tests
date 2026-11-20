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
use App\Modules\Chat\Tools\ToolRegistry;
use Mockery;
use Tests\TestCase;

/**
 * Regression coverage for tool allowlists resolved from the topics table.
 *
 * A DB-managed topic whose `allowed_tools` column is empty used to produce an
 * empty allowlist, so every tool call (e.g. `candidates`) failed with
 * "Tool 'candidates' is not authorized for the current context."
 */
class ChatAllowedToolsFallbackTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_topic_with_empty_allowlist_falls_back_to_config_tools(): void
    {
        config(['chat.tools.enabled' => true]);

        $service = $this->makeService([
            'allowed_tools' => [],
            'default_collection' => 'jobvision-chat',
        ]);

        $names = $this->exportedToolNames($service);

        $this->assertContains('candidates', $names);
    }

    public function test_topic_allowlist_still_restricts_exported_tools(): void
    {
        config(['chat.tools.enabled' => true]);

        $service = $this->makeService([
            'allowed_tools' => ['retrieve_context'],
            'default_collection' => 'jobvision-chat',
        ]);

        $names = $this->exportedToolNames($service);

        $this->assertNotContains('candidates', $names);
    }

    /**
     * @param  array<string, mixed>  $topic
     */
    protected function makeService(array $topic): ChatQueryService
    {
        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);

        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldReceive('firstEnabledSlug')->andReturn('engineering');
        $topics->shouldReceive('get')->with('engineering')->andReturn($topic);

        return new ChatQueryService(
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
    }

    /**
     * @return array<int, string>
     */
    protected function exportedToolNames(ChatQueryService $service): array
    {
        return array_map(
            static fn (array $tool): string => (string) ($tool['function']['name'] ?? ''),
            $service->resolveTools(null, 'test-user')
        );
    }
}
