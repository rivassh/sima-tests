<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * BDD Feature: Conversation History
 *
 * As a QA engineer
 * I want to verify conversation history endpoints
 * So that users can list and retrieve their chat conversations.
 *
 * Note: ChatConversation and ChatMessage models do not use HasFactory,
 * so records are created directly via ::create().
 */
class ChatConversationBddTest extends TestCase
{
    #[Test]
    public function list_conversations_returns_user_threads(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $userId = (string) $user->getAuthIdentifier();

        for ($i = 0; $i < 3; $i++) {
            \App\Modules\Chat\Models\ChatConversation::create([
                'user_id' => $userId,
                'title' => null,
            ]);
        }

        $this->getJson('/api/v1/chat/conversations')->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    #[Test]
    public function list_conversations_is_limited_to_max_turns(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $userId = (string) $user->getAuthIdentifier();

        for ($i = 0; $i < 25; $i++) {
            \App\Modules\Chat\Models\ChatConversation::create([
                'user_id' => $userId,
                'title' => null,
            ]);
        }

        $this->getJson('/api/v1/chat/conversations')->assertStatus(200);
        $data = $this->getJson('/api/v1/chat/conversations')->json('data');
        $this->assertLessThanOrEqual(20, count($data));
    }

    #[Test]
    public function list_conversations_ordered_most_recent_first(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $userId = (string) $user->getAuthIdentifier();

        $c1 = \App\Modules\Chat\Models\ChatConversation::create([
            'user_id' => $userId,
            'title' => null,
        ]);
        sleep(1);
        $c2 = \App\Modules\Chat\Models\ChatConversation::create([
            'user_id' => $userId,
            'title' => null,
        ]);

        $response = $this->getJson('/api/v1/chat/conversations')->assertStatus(200);

        $ids = array_column($response->json('data'), 'id');
        $this->assertEquals($c2->id, $ids[0]);
        $this->assertEquals($c1->id, $ids[1]);
    }

    #[Test]
    public function list_conversations_empty_for_user_without_conversations(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/chat/conversations')->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    #[Test]
    public function get_conversation_messages_returns_history(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $userId = (string) $user->getAuthIdentifier();

        $conversation = \App\Modules\Chat\Models\ChatConversation::create([
            'user_id' => $userId,
            'title' => null,
        ]);

        for ($i = 0; $i < 3; $i++) {
            \App\Modules\Chat\Models\ChatMessage::create([
                'conversation_id' => $conversation->id,
                'role' => $i % 2 === 0 ? 'user' : 'assistant',
                'content' => 'test message ' . $i,
            ]);
        }

        $this->getJson("/api/v1/chat/conversations/{$conversation->id}")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    #[Test]
    public function get_nonexistent_conversation_returns_404(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/chat/conversations/999999')->assertStatus(404);
    }

    #[Test]
    public function user_can_only_see_own_conversations(): void
    {
        $userA = User::factory()->create();
        Sanctum::actingAs($userA);
        $userIdA = (string) $userA->getAuthIdentifier();

        for ($i = 0; $i < 2; $i++) {
            \App\Modules\Chat\Models\ChatConversation::create([
                'user_id' => $userIdA,
                'title' => null,
            ]);
        }
        $userB = User::factory()->create();
        $userIdB = (string) $userB->getAuthIdentifier();
        for ($i = 0; $i < 3; $i++) {
            \App\Modules\Chat\Models\ChatConversation::create([
                'user_id' => $userIdB,
                'title' => null,
            ]);
        }

        $this->getJson('/api/v1/chat/conversations')->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }
}
