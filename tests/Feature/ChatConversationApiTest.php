<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Models\ChatConversation;
use App\Modules\Chat\Models\ChatMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Chat Conversation API Tests (TASK-014)
 *
 * Tests for listing user conversations and retrieving conversation messages.
 */
class ChatConversationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_list_their_conversations(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $conversation = ChatConversation::create([
            'user_id' => $user->id,
            'title' => 'Test Chat',
        ]);
        ChatMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'Hello',
        ]);

        $response = $this->getJson('/api/v1/chat/conversations');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'data' => [
                '*' => [
                    'id',
                    'title',
                    'message_count',
                    'created_at',
                ],
            ],
        ]);

        $this->assertCount(1, $response->json('data'));
    }

    public function test_user_can_retrieve_conversation_messages(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $conversation = ChatConversation::create([
            'user_id' => $user->id,
            'title' => 'Test Chat',
        ]);
        ChatMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'Hello',
        ]);
        ChatMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'Hi there!',
        ]);

        $response = $this->getJson("/api/v1/chat/conversations/{$conversation->id}");

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'data' => [
                '*' => ['role', 'content', 'conversation_id'],
            ],
        ]);

        $this->assertCount(2, $response->json('data'));
    }

    public function test_unknown_conversation_returns_404(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->getJson('/api/v1/chat/conversations/999999');

        $response->assertStatus(404);
    }
}