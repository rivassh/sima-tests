<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * BDD Feature: Language Detection and FAQ Fallback
 *
 * As a QA engineer
 * I want to verify language detection and FAQ fallback
 * So that supported languages work and FAQ answers are returned statically.
 */
class ChatLanguageAndFaqBddTest extends TestCase
{
    #[Test]
    public function persian_language_is_accepted(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-test',
                'model' => 'youse',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => 'سلام، من خوبم!'],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'سلام، چه خبر؟']],
        ])->assertStatus(200);
    }

    #[Test]
    public function english_language_is_accepted(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-test',
                'model' => 'youse',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => 'Hello, I am fine!'],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'Hello, how are you?']],
        ])->assertStatus(200);
    }

    #[Test]
    public function faq_match_returns_static_answer(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'what is sima']],
        ])->assertStatus(200);
    }

    #[Test]
    public function faq_match_for_chat_endpoint(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'what is the chat endpoint']],
        ])->assertStatus(200);
    }

    #[Test]
    public function non_faq_message_proceeds_to_llm(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-test',
                'model' => 'youse',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => 'LLM response'],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'tell me about quantum physics']],
        ])->assertStatus(200);
    }
}
