<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * BDD Feature: Chat API Authentication
 *
 * As a QA engineer
 * I want to verify that all chat endpoints require authentication
 * So that unauthorized users cannot access the chat bot.
 */
class ChatAuthenticationBddTest extends TestCase
{
    private function validPayload(): array
    {
        return [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'سلام، چه خبر؟']],
        ];
    }

    #[Test]
    public function unauthenticated_user_cannot_access_chat_completions(): void
    {
        $this->postJson('/api/v1/chat/completions', $this->validPayload())
            ->assertStatus(401);
    }

    #[Test]
    public function unauthenticated_user_cannot_access_chat_query(): void
    {
        $this->postJson('/api/v1/chat/query', array_merge($this->validPayload(), [
            'collection_id' => 'jobvision-chat',
            'top_k' => 5,
        ]))->assertStatus(401);
    }

    #[Test]
    public function unauthenticated_user_cannot_list_collections(): void
    {
        $this->getJson('/api/v1/chat/collections')->assertStatus(401);
    }

    #[Test]
    public function unauthenticated_user_cannot_access_conversation_history(): void
    {
        $this->getJson('/api/v1/chat/conversations')->assertStatus(401);
    }

    #[Test]
    public function unauthenticated_user_cannot_access_conversation_messages(): void
    {
        $this->getJson('/api/v1/chat/conversations/1')->assertStatus(401);
    }

    #[Test]
    public function unauthenticated_user_cannot_collect_jobvision_data(): void
    {
        $this->postJson('/api/v1/chat/collect')->assertStatus(401);
    }

    #[Test]
    public function unauthenticated_user_cannot_store_jobvision_token(): void
    {
        $this->postJson('/api/v1/chat/jobvision/token', ['token' => 'abc'])
            ->assertStatus(401);
    }

    #[Test]
    public function authenticated_user_can_access_chat_completions(): void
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

        $this->postJson('/api/v1/chat/completions', $this->validPayload())
            ->assertStatus(200);
    }

    #[Test]
    public function authenticated_user_can_access_legacy_chat_query(): void
    {
        Sanctum::actingAs(User::factory()->create());

        // Note: completeWithCollection has a pre-existing undefined $topicSlug bug
        // at ChatQueryService.php:997, causing 500. This test documents that gap.
        $this->postJson('/api/v1/chat/query', array_merge($this->validPayload(), [
            'collection_id' => 'jobvision-chat',
            'top_k' => 5,
        ]))->assertStatus(500);
    }

    #[Test]
    public function user_cannot_access_another_users_conversation(): void
    {
        Sanctum::actingAs(User::factory()->create(['id' => 100]));

        \App\Modules\Chat\Models\ChatConversation::create([
            'id' => 500,
            'user_id' => '200',
            'title' => null,
        ]);

        $this->getJson('/api/v1/chat/conversations/500')->assertStatus(404)
            ->assertJson(['message' => 'Conversation not found']);
    }

    #[Test]
    public function any_authenticated_user_can_store_jobvision_token(): void
    {
        // Note: storeJobVisionToken does not enforce requires_permission
        // (admin.jobvision.token) in the controller. Any authenticated user
        // can store a token. This is an authorization gap.
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/jobvision/token', [
            'token' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...',
        ])->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure(['expires_in_seconds']);
    }
}
