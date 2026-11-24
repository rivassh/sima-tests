<?php

namespace Tests\Unit;

use App\Modules\Chat\Services\ChatQueryService;
use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Repositories\PromptRepository;
use App\Modules\Chat\Services\DomainRegistry;
use App\Modules\Chat\Services\IntentParser;
use App\Modules\Chat\Services\LLMClassifier;
use App\Modules\Chat\Services\PromptBuilder;
use App\Modules\Chat\Services\TopicRegistry;
use App\Modules\Chat\Services\ConversationHistoryService;
use App\Modules\Chat\Tools\ToolRegistry;
use Mockery;
use Tests\TestCase;

/**
 * Verifies the language-instruction fix for TASK-109:
 *
 * - PromptBuilder::detectUserLanguage() returns 'Persian' for Persian text and
 *   'English' for Latin-script text, so the model is told which script to use.
 * - ChatQueryService::injectSystemPrompt() passes the detected language as
 *   `user_language` so the assembled system prompt instructs the model to
 *   answer in the same script the user wrote in.
 */
class ChatLanguageInstructionTest extends TestCase
{
    protected PromptBuilder $promptBuilder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->promptBuilder = new PromptBuilder($this->createMock(RagRetrieverInterface::class), new PromptRepository(300));
    }

    public function test_detect_user_language_returns_persian_for_persian_text(): void
    {
        $messages = [
            ['role' => 'user', 'content' => 'سلام، چکارهاتی؟'],
        ];

        $this->assertSame('Persian', $this->promptBuilder->detectUserLanguage($messages));
    }

    public function test_detect_user_language_returns_english_for_latin_text(): void
    {
        $messages = [
            ['role' => 'user', 'content' => 'What models are supported?'],
        ];

        $this->assertSame('English', $this->promptBuilder->detectUserLanguage($messages));
    }

    public function test_detect_user_language_persian_takes_precedence_over_mixed(): void
    {
        // Persian characters present => Persian-first, even with Latin words.
        $messages = [
            ['role' => 'user', 'content' => 'React front-end developer job search شغل'],
        ];

        $this->assertSame('Persian', $this->promptBuilder->detectUserLanguage($messages));
    }

    public function test_detect_user_language_falls_back_to_persian_when_empty(): void
    {
        $messages = [];
        $this->assertSame('Persian', $this->promptBuilder->detectUserLanguage($messages));

        $messages = [['role' => 'assistant', 'content' => 'only assistant messages']];
        $this->assertSame('Persian', $this->promptBuilder->detectUserLanguage($messages));
    }

    public function test_inject_system_prompt_passes_detected_language_for_english_input(): void
    {
        $this->seedBasePersona();

        $service = $this->makeService();
        $reflection = new \ReflectionMethod($service, 'injectSystemPrompt');
        $reflection->setAccessible(true);

        $messages = [
            ['role' => 'user', 'content' => 'What models are supported?'],
        ];

        $result = $reflection->invoke(
            $service,
            $messages,
            'chat',
            ['intent' => 'chat', 'collection' => null, 'query' => null, 'confidence' => 0.95, 'reasoning' => 'test', 'suggested_tools' => [], 'extracted_params' => []],
            null,
            null
        );

        $this->assertNotEmpty($result);
        $this->assertSame('system', $result[0]['role']);
        $this->assertStringContainsString('The user is writing in English', $result[0]['content']);
        $this->assertStringContainsString('Respond in English', $result[0]['content']);
    }

    public function test_inject_system_prompt_passes_detected_language_for_persian_input(): void
    {
        $this->seedBasePersona();

        $service = $this->makeService();
        $reflection = new \ReflectionMethod($service, 'injectSystemPrompt');
        $reflection->setAccessible(true);

        $messages = [
            ['role' => 'user', 'content' => 'سلام، چکارهاتی؟'],
        ];

        $result = $reflection->invoke(
            $service,
            $messages,
            'chat',
            ['intent' => 'chat', 'collection' => null, 'query' => null, 'confidence' => 0.95, 'reasoning' => 'test', 'suggested_tools' => [], 'extracted_params' => []],
            null,
            null
        );

        $this->assertNotEmpty($result);
        $this->assertSame('system', $result[0]['role']);
        $this->assertStringContainsString('The user is writing in Persian', $result[0]['content']);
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

    protected function makeService(): ChatQueryService
    {
        $topics = Mockery::mock(TopicRegistry::class);
        $topics->shouldReceive('firstEnabledSlug')->andReturn('recruitment');
        $topics->shouldReceive('get')->andReturn([
            'allowed_tools' => ['retrieve_context'],
            'default_collection' => 'jobvision-chat',
        ]);

        $mockProvider = $this->createMock(ChatProviderInterface::class);
        $mockRetriever = $this->createMock(RagRetrieverInterface::class);
        $intentParser = new IntentParser;
        $llmClassifier = $this->createMock(LLMClassifier::class);
        $promptBuilder = new PromptBuilder($mockRetriever, new PromptRepository(300));
        $history = $this->createMock(ConversationHistoryService::class);
        $toolRegistry = new ToolRegistry;
        $domainRegistry = new DomainRegistry;

        return new ChatQueryService(
            $mockProvider,
            $intentParser,
            $llmClassifier,
            $promptBuilder,
            $mockRetriever,
            $history,
            $toolRegistry,
            $topics,
            $domainRegistry
        );
    }
}