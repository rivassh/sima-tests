<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Chat\Models\Prompt;
use App\Modules\Chat\Services\ChatQueryService;
use App\Modules\Chat\Tools\FinalAnswerTool;
use Tests\TestCase;

class GenerativeUiFlagTest extends TestCase
{
    public function test_default_generative_ui_is_disabled(): void
    {
        $this->assertFalse(config('chat.generative_ui.enabled'));
    }

    public function test_final_answer_tool_links_description_omits_generative_ui_when_disabled(): void
    {
        config(['chat.generative_ui.enabled' => false]);

        $tool = new FinalAnswerTool;
        $definition = $tool->definition();

        $this->assertArrayHasKey('links', $definition['parameters']['properties']);
        $linksDescription = $definition['parameters']['properties']['links']['description'];
        $this->assertStringNotContainsString('generative UI', $linksDescription);
    }

    public function test_final_answer_tool_links_description_includes_generative_ui_when_enabled(): void
    {
        config(['chat.generative_ui.enabled' => true]);

        $tool = new FinalAnswerTool;
        $definition = $tool->definition();

        $linksDescription = $definition['parameters']['properties']['links']['description'];
        $this->assertStringContainsString('generative UI', $linksDescription);
    }

    public function test_inject_system_prompt_omits_generative_ui_when_disabled(): void
    {
        config(['chat.generative_ui.enabled' => false]);

        Prompt::create([
            'slug' => 'base.persona',
            'name' => 'Base persona',
            'type' => 'base',
            'intent' => null,
            'content' => "You are a helpful assistant.\n\n{{response_structure}}",
            'variables' => ['current_date', 'user_language', 'available_tools', 'response_structure'],
            'config' => [],
            'version' => 1,
            'is_active' => true,
            'is_default' => true,
            'description' => 'Test base persona',
        ]);

        $service = $this->makeService();
        $reflection = new \ReflectionMethod($service, 'injectSystemPrompt');
        $reflection->setAccessible(true);

        $messages = [['role' => 'user', 'content' => 'test']];
        $result = $reflection->invoke($service, $messages, 'chat', [], 'recruitment');

        $systemPrompt = $result[0]['content'] ?? '';
        $this->assertStringContainsString('{{response_structure}}' === '' ? '' : 'You are a helpful assistant', $systemPrompt);
        $this->assertStringNotContainsString('generative UI', $systemPrompt);
    }

    public function test_inject_system_prompt_includes_generative_ui_when_enabled(): void
    {
        config(['chat.generative_ui.enabled' => true]);

        Prompt::create([
            'slug' => 'base.persona',
            'name' => 'Base persona',
            'type' => 'base',
            'intent' => null,
            'content' => "You are a helpful assistant.\n\n{{response_structure}}",
            'variables' => ['current_date', 'user_language', 'available_tools', 'response_structure'],
            'config' => [],
            'version' => 1,
            'is_active' => true,
            'is_default' => true,
            'description' => 'Test base persona',
        ]);

        $service = $this->makeService();
        $reflection = new \ReflectionMethod($service, 'injectSystemPrompt');
        $reflection->setAccessible(true);

        $messages = [['role' => 'user', 'content' => 'test']];
        $result = $reflection->invoke($service, $messages, 'chat', [], 'recruitment');

        $systemPrompt = $result[0]['content'] ?? '';
        $this->assertStringContainsString('generative UI', $systemPrompt);
    }

    protected function makeService(): ChatQueryService
    {
        return app(ChatQueryService::class);
    }
}
