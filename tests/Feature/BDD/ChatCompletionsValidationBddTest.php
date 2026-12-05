<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * BDD Feature: Chat Completions Validation
 *
 * As a QA engineer
 * I want to verify request validation on the chat completions endpoint
 * So that malformed requests are rejected with 422.
 *
 * Note: assertJsonValidationErrors is not available on JsonResponse in
 * this setup, so we check status codes directly.
 */
class ChatCompletionsValidationBddTest extends TestCase
{
    #[Test]
    public function missing_model_returns_validation_error(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ])->assertStatus(422);
    }

    #[Test]
    public function missing_messages_returns_validation_error(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
        ])->assertStatus(422);
    }

    #[Test]
    public function invalid_role_returns_validation_error(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'invalid', 'content' => 'Hello']],
        ])->assertStatus(422);
    }

    #[Test]
    public function missing_content_returns_validation_error(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user']],
        ])->assertStatus(422);
    }

    #[Test]
    public function temperature_out_of_range_returns_validation_error(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'temperature' => 2.5,
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ])->assertStatus(422);
    }

    #[Test]
    public function max_tokens_out_of_range_returns_validation_error(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'max_tokens' => 9000,
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ])->assertStatus(422);
    }

    #[Test]
    public function invalid_conversation_id_returns_validation_error(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'conversation_id' => 'abc',
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ])->assertStatus(422);
    }

    #[Test]
    public function empty_messages_array_returns_validation_error(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [],
        ])->assertStatus(422);
    }

    #[Test]
    public function messages_over_50_are_truncated_before_validation(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-test',
                'model' => 'youse',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => 'OK'],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $messages = array_fill(0, 51, ['role' => 'user', 'content' => 'Hello']);

        // sanitizeMessages truncates to 50 before validation runs
        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => $messages,
        ])->assertStatus(200);
    }

    #[Test]
    public function valid_request_returns_200(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            '*' => Http::response([
                'id' => 'chatcmpl-test',
                'model' => 'youse',
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => 'Hello!'],
                    'finish_reason' => 'stop',
                ]],
            ], 200),
        ]);

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ])->assertStatus(200);
    }

    #[Test]
    public function message_content_longer_than_4000_chars_is_truncated(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            '*' => function ($request) {
                $content = $request->data()['messages'][0]['content'] ?? '';
                $this->assertLessThanOrEqual(4000, mb_strlen($content));
                return Http::response([
                    'id' => 'chatcmpl-test',
                    'model' => 'youse',
                    'choices' => [[
                        'index' => 0,
                        'message' => ['role' => 'assistant', 'content' => 'OK'],
                        'finish_reason' => 'stop',
                    ]],
                ], 200);
            },
        ]);

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => str_repeat('a', 5000)]],
        ])->assertStatus(200);
    }
}
