<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\ConversationRepositoryInterface;
use App\Modules\Chat\Models\ChatConversation;

/**
 * ConversationHistoryService
 *
 * Owns the "history accompanies every prompt" contract of the chat flow:
 *  1. resolve the conversation a request belongs to,
 *  2. merge the stored turns with the messages the client sent,
 *  3. persist the new turns (user + assistant).
 *
 * The merge is additive: a client that only sends the new message still gets
 * the full thread, and a client that sends the whole thread (the OpenAI
 * convention) never sees its own messages duplicated.
 */
class ConversationHistoryService
{
    public function __construct(
        private ConversationRepositoryInterface $repository
    ) {}

    public function resolveConversation(?string $conversationId, ?string $userId = null, ?string $guestUuid = null): ChatConversation
    {
        return $this->repository->resolveConversation($conversationId, $userId, $guestUuid);
    }

    /**
     * Build the message array that will be sent to the LLM.
     *
     * @param  array  $clientMessages  Messages sent by the client.
     * @param  array  $storedMessages  Turns previously persisted for this conversation.
     * @return array Merged messages, oldest first.
     */
    public function merge(array $clientMessages, array $storedMessages): array
    {
        if (empty($storedMessages)) {
            return $clientMessages;
        }

        $clientFingerprints = array_map(
            fn (array $message) => $this->fingerprint($message['role'] ?? '', $message['content'] ?? ''),
            $clientMessages
        );

        $missing = [];

        foreach ($storedMessages as $message) {
            $fingerprint = $this->fingerprint($message['role'] ?? '', $message['content'] ?? '');

            if (! in_array($fingerprint, $clientFingerprints, true)) {
                $missing[] = $message;
            }
        }

        return array_merge($missing, $clientMessages);
    }

    /**
     * Persist the client messages that are not yet stored, plus the answer.
     *
     * @param  array<string, mixed>  $message
     */
    public function persist(array $clientMessages, array $storedMessages, ChatConversation $conversation, string $answer, array $metadata = []): void
    {
        $known = array_map(
            fn (array $message) => $this->fingerprint($message['role'] ?? '', $message['content'] ?? ''),
            $storedMessages
        );

        foreach ($clientMessages as $message) {
            $role = (string) ($message['role'] ?? 'user');
            $content = (string) ($message['content'] ?? '');

            if ($content === '') {
                continue;
            }

            $fingerprint = $this->fingerprint($role, $content);

            if (in_array($fingerprint, $known, true)) {
                continue;
            }

            $known[] = $fingerprint;
            $this->repository->storeMessage((int) $conversation->id, $role, $content, [], $message['uuid'] ?? null);
        }

        if ($answer !== '') {
            $this->repository->storeMessage((int) $conversation->id, 'assistant', $answer, $metadata);
        }
    }

    /**
     * Return the persisted turns of a conversation, oldest first.
     *
     * @return array<int, array{role: string, content: string}>
     */
    public function recentMessages(int $conversationId): array
    {
        return $this->repository->recentMessages($conversationId, (int) config('chat.history.max_turns', 20));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function saveContext(int $conversationId, array $context): void
    {
        $this->repository->saveContext($conversationId, $context);
    }

    private function fingerprint(string $role, string $content): string
    {
        return md5($role."\0".$content);
    }
}
