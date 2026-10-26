<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Modules\Chat\Contracts\ConversationRepositoryInterface;
use App\Modules\Chat\Models\ChatConversation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * As a Platform Operator
 * I want chat history to be persisted per user
 * So that conversation context is maintained across multiple turns.
 */
class ChatHistoryPersistenceBddTest extends TestCase
{
    private ConversationRepositoryInterface $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = app(ConversationRepositoryInterface::class);
    }

    public function test_chat_history_is_stored_in_database(): void
    {
        DB::table('chat_messages')->truncate();
        DB::table('chat_conversations')->truncate();

        $conversation = ChatConversation::create(['user_id' => 'test-user', 'title' => 'test']);

        $this->repository->storeMessage($conversation->id, 'user', 'Hello, how are you?');
        $this->repository->storeMessage($conversation->id, 'assistant', 'I am doing well, thank you!');

        $messages = $this->repository->recentMessages($conversation->id, 50);

        $this->assertCount(2, $messages);
        $roles = array_column($messages, 'role');
        $this->assertContains('user', $roles);
        $this->assertContains('assistant', $roles);
    }

    public function test_chat_history_merges_across_turns(): void
    {
        DB::table('chat_messages')->truncate();
        DB::table('chat_conversations')->truncate();

        $conversation = ChatConversation::create(['user_id' => 'test-user', 'title' => 'test']);

        $this->repository->storeMessage($conversation->id, 'user', 'First question');
        $this->repository->storeMessage($conversation->id, 'assistant', 'First answer');
        $this->repository->storeMessage($conversation->id, 'user', 'Second question');
        $this->repository->storeMessage($conversation->id, 'assistant', 'Second answer');

        $stored = $this->repository->recentMessages($conversation->id, 50);

        $this->assertCount(4, $stored);
    }

    public function test_chat_history_persists_assistant_response_with_metadata(): void
    {
        DB::table('chat_messages')->truncate();
        DB::table('chat_conversations')->truncate();

        $conversation = ChatConversation::create(['user_id' => 'test-user', 'title' => 'test']);

        $this->repository->storeMessage($conversation->id, 'assistant', 'Here is the answer', ['intent' => 'chat', 'tool' => 'search']);

        // Verify metadata is stored in database (recentMessages() only returns role/content)
        $stored = DB::table('chat_messages')
            ->where('conversation_id', $conversation->id)
            ->first();

        $this->assertNotNull($stored);
        $this->assertEquals('assistant', $stored->role);
        $this->assertEquals('Here is the answer', $stored->content);
        $this->assertJsonStringEqualsJsonString(json_encode(['intent' => 'chat', 'tool' => 'search']), $stored->metadata);
    }

    public function test_chat_history_resolves_new_conversation(): void
    {
        DB::table('chat_messages')->truncate();
        DB::table('chat_conversations')->truncate();

        $conversation = $this->repository->resolveConversation(null, 'user_123');

        $this->assertInstanceOf(ChatConversation::class, $conversation);
        $this->assertEquals('user_123', $conversation->user_id);
    }

    public function test_chat_history_resolves_existing_conversation(): void
    {
        DB::table('chat_messages')->truncate();
        DB::table('chat_conversations')->truncate();

        $conversation = ChatConversation::create(['user_id' => 'user_123', 'title' => 'test']);

        $conversation2 = $this->repository->resolveConversation((string) $conversation->id, 'user_123');

        $this->assertEquals($conversation->id, $conversation2->id);
    }
}
