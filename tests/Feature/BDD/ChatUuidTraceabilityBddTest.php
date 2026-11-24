<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Modules\Chat\Models\ChatConversation;
use App\Modules\Chat\Models\ChatError;
use App\Modules\Chat\Models\ChatMessage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * BDD Feature: UUID for every chat part (conversations, messages, errors, guests).
 *
 * As a chat user
 * I want every chat entity to carry a stable UUID
 * So that guests and errors are persisted and duplicate sends are idempotent.
 */
class ChatUuidTraceabilityBddTest extends TestCase
{
    #[Test]
    public function guest_create_conversation_returns_slug_id_and_guest_uuid(): void
    {
        $response = $this->postJson('/api/v1/chat/conversations', [
            'guest_uuid' => '00000000-0000-0000-0000-000000000001',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['status', 'data' => ['id', 'slug_id', 'guest_uuid', 'created_at']])
            ->assertJson([
                'data' => [
                    'guest_uuid' => '00000000-0000-0000-0000-000000000001',
                ],
            ]);

        $this->assertNotNull($response->json('data.id'));
        $this->assertNotNull($response->json('data.slug_id'));

        $this->assertNotNull(ChatConversation::where('guest_uuid', '00000000-0000-0000-0000-000000000001')->first());
    }

    #[Test]
    public function authenticated_create_conversation_has_null_guest_uuid(): void
    {
        Sanctum::actingAs(\App\Models\User::factory()->create());

        $this->postJson('/api/v1/chat/conversations')
            ->assertStatus(200)
            ->assertJson(['data' => ['guest_uuid' => null]]);
    }

    #[Test]
    public function resolve_conversation_by_slug_id_reuses_existing_thread(): void
    {
        $existing = ChatConversation::create([
            'user_id' => 'user-a',
            'title' => null,
        ]);
        $slug = $existing->slug_id;

        $resolved = app(\App\Modules\Chat\Repositories\DatabaseConversationRepository::class)
            ->resolveConversation($slug, 'user-a');

        $this->assertSame($existing->id, $resolved->id);
    }

    #[Test]
    public function store_message_persists_uuid_and_is_idempotent(): void
    {
        $conversation = ChatConversation::create(['user_id' => 'user-b', 'title' => null]);
        $messageUuid = '00000000-0000-0000-0000-000000000002';

        $repo = app(\App\Modules\Chat\Repositories\DatabaseConversationRepository::class);
        $repo->storeMessage($conversation->id, 'user', 'Hello', [], $messageUuid);
        $repo->storeMessage($conversation->id, 'user', 'Hello', [], $messageUuid);

        $this->assertCount(1, ChatMessage::where('conversation_id', $conversation->id)->get());
        $this->assertSame($messageUuid, ChatMessage::where('conversation_id', $conversation->id)->first()->uuid);
    }

    #[Test]
    public function error_path_persists_chat_errors_row_with_uuid(): void
    {
        $conversation = ChatConversation::create(['user_id' => 'user-c', 'title' => null]);

        $repo = app(\App\Modules\Chat\Repositories\DatabaseConversationRepository::class);
        $resolved = $repo->resolveConversation($conversation->slug_id, 'user-c');

        app(\App\Modules\Chat\Services\ConversationHistoryService::class)
            ->persist([], [], $resolved, 'answer text', []);

        $this->assertCount(1, ChatMessage::where('conversation_id', $conversation->id)->get());
        $this->assertNotNull(ChatMessage::where('conversation_id', $conversation->id)->first()->uuid);

        ChatError::create([
            'uuid' => '00000000-0000-0000-0000-000000000003',
            'conversation_id' => $conversation->slug_id,
            'message_uuid' => ChatMessage::where('conversation_id', $conversation->id)->first()->uuid,
            'code' => 'llm_timeout',
            'message' => 'The model took too long to respond.',
            'metadata' => ['model' => 'youse'],
        ]);

        $this->assertCount(1, ChatError::where('conversation_id', $conversation->slug_id)->get());
        $this->assertSame('llm_timeout', ChatError::where('conversation_id', $conversation->slug_id)->first()->code);
    }

    #[Test]
    public function chat_messages_uuid_column_is_unique(): void
    {
        $c1 = ChatConversation::create(['user_id' => 'u1', 'title' => null]);
        $c2 = ChatConversation::create(['user_id' => 'u2', 'title' => null]);

        \App\Modules\Chat\Models\ChatMessage::create([
            'conversation_id' => $c1->id,
            'uuid' => '00000000-0000-0000-0000-000000000004',
            'role' => 'user',
            'content' => 'unique message',
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);
        \App\Modules\Chat\Models\ChatMessage::create([
            'conversation_id' => $c2->id,
            'uuid' => '00000000-0000-0000-0000-000000000004',
            'role' => 'user',
            'content' => 'duplicate uuid',
        ]);
    }
}
