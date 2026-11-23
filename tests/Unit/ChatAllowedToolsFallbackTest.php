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

        // Empty topic allowlist exposes only public tools (final_answer),
        // never the full registry or topic-scoped tools like candidates.
        $this->assertContains('final_answer', $names);
        $this->assertNotContains('candidates', $names);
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

    public function test_final_answer_is_always_in_exported_tools(): void
    {
        config(['chat.tools.enabled' => true]);

        // Empty topic allowlist -> only public tools (final_answer).
        $service = $this->makeService([
            'allowed_tools' => [],
            'default_collection' => 'jobvision-chat',
        ]);

        $names = $this->exportedToolNames($service);

        $this->assertContains('final_answer', $names);
        $this->assertNotContains('candidates', $names);
    }

    public function test_final_answer_in_exported_tools_with_topic_allowlist(): void
    {
        config(['chat.tools.enabled' => true]);

        // Non-empty topic allowlist still includes public final_answer.
        $service = $this->makeService([
            'allowed_tools' => ['retrieve_context'],
            'default_collection' => 'jobvision-chat',
        ]);

        $names = $this->exportedToolNames($service);

        $this->assertContains('final_answer', $names);
        // retrieve_context is not registered in this test registry, so it is
        // not exported; candidates is not in the topic allowlist either.
        $this->assertNotContains('candidates', $names);
    }

    /**
     * @param  array<string, mixed>  $topic
     */
    protected function makeService(array $topic): ChatQueryService
    {
        $registry = new ToolRegistry;
        $registry->registerTool(new CandidatesTool);
        $registry->registerTool(new FinalAnswerTool);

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
