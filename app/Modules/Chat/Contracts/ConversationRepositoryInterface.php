<?php

namespace App\Modules\Chat\Contracts;

use App\Modules\Chat\Models\ChatConversation;

/**
 * Storage contract for chat conversation history.
 *
 * Implemented by DatabaseConversationRepository; the chat orchestrator only
 * depends on this interface so the storage engine can be swapped.
 */
interface ConversationRepositoryInterface
{
    /**
     * Resolve (or create) the conversation a request belongs to.
     *
     * An unknown or absent id yields a freshly created conversation — a client
     * can never attach itself to another client's thread by guessing an id.
     */
    public function resolveConversation(?string $conversationId, ?string $userId = null): ChatConversation;

    /**
     * Persist a message into a conversation.
     */
    public function storeMessage(int $conversationId, string $role, string $content, array $metadata = []): void;

    /**
     * Return the stored messages of a conversation, oldest first.
     *
     * @return array<int, array{role: string, content: string}>
     */
    public function recentMessages(int $conversationId, int $limit): array;

    /**
     * Return the persisted, non-sensitive tool/conversation context.
     *
     * @return array<string, mixed>
     */
    public function getContext(int $conversationId): array;

    /**
     * Merge non-sensitive context into a conversation.
     *
     * @param  array<string, mixed>  $context
     */
    public function saveContext(int $conversationId, array $context): void;

    /**
     * Search conversations for a user, optionally filtered by message metadata.
     *
     * @param  array<string, mixed>  $filters
     * @return \Illuminate\Database\Eloquent\Collection<int, ChatConversation>
     */
    public function searchConversations(string $userId, array $filters = [], int $limit = 20);

    /**
     * Get a conversation with its messages if owned by the given user.
     *
     * @return object|null
     */
    public function getConversationWithMessages(int $conversationId, string $userId, int $limit): ?object;

    /**
     * Delete a conversation and its messages if owned by the given user.
     */
    public function deleteConversation(int $conversationId, string $userId): bool;
}
