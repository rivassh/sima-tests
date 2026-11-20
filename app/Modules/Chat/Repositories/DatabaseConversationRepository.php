<?php

namespace App\Modules\Chat\Repositories;

use App\Modules\Chat\Contracts\ConversationRepositoryInterface;
use App\Modules\Chat\Models\ChatConversation;
use App\Modules\Chat\Models\ChatMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Stores chat history in the `chat_conversations` / `chat_messages` tables.
 */
class DatabaseConversationRepository implements ConversationRepositoryInterface
{
    public function resolveConversation(?string $conversationId, ?string $userId = null): ChatConversation
    {
        if ($conversationId !== null && $conversationId !== '' && ctype_digit($conversationId)) {
            $existing = ChatConversation::find((int) $conversationId);

            if ($existing && (string) $existing->user_id === (string) $userId) {
                return $existing;
            }
        }

        return ChatConversation::create([
            'user_id' => $userId,
            'title' => null,
        ]);
    }

    public function storeMessage(int $conversationId, string $role, string $content, array $metadata = []): void
    {
        if ($content === '') {
            return;
        }

        try {
            $lastMessage = ChatMessage::where('conversation_id', $conversationId)
                ->orderBy('created_at', 'desc')
                ->first();

            if ($lastMessage && $lastMessage->role === $role && $lastMessage->content === $content) {
                return;
            }

            ChatMessage::create([
                'conversation_id' => $conversationId,
                'role' => $role,
                'content' => $content,
                'metadata' => $metadata ?: null,
            ]);
        } catch (\Throwable $e) {
            // History persistence must never break the chat answer itself.
            Log::warning('Failed to store chat message', [
                'conversation_id' => $conversationId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function recentMessages(int $conversationId, int $limit): array
    {
        try {
            return ChatMessage::where('conversation_id', $conversationId)
                ->orderBy('created_at', 'desc')
                ->orderBy('id', 'desc')
                ->limit($limit)
                ->get()
                ->reverse()
                ->map(fn (ChatMessage $message) => [
                    'role' => $message->role,
                    'content' => $message->content,
                ])
                ->all();
        } catch (\Throwable $e) {
            Log::warning('Failed to read chat history', [
                'conversation_id' => $conversationId,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    public function getContext(int $conversationId): array
    {
        try {
            $context = ChatConversation::whereKey($conversationId)->first()?->context;

            return is_array($context) ? $context : [];
        } catch (\Throwable $e) {
            Log::warning('Failed to read conversation context', [
                'conversation_id' => $conversationId,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    public function saveContext(int $conversationId, array $context): void
    {
        if ($context === []) {
            return;
        }

        try {
            $save = function () use ($conversationId, $context): void {
                $conversation = ChatConversation::whereKey($conversationId)
                    ->lockForUpdate()
                    ->first();

                if ($conversation === null) {
                    return;
                }

                $conversation->context = array_merge($conversation->context ?? [], $context);
                $conversation->save();
            };

            // Tests (and callers already inside a transaction) may already hold
            // a transaction; SQLite does not support nested BEGIN.
            if (DB::transactionLevel() > 0) {
                $save();
            } else {
                DB::transaction($save);
            }
        } catch (\Throwable $e) {
            // Tool state is an optimization for continuity; a persistence
            // failure must not break the user-facing answer.
            Log::warning('Failed to save conversation context', [
                'conversation_id' => $conversationId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function searchConversations(string $userId, array $filters = [], int $limit = 20)
    {
        $query = ChatConversation::where('user_id', $userId)
            ->orderBy('updated_at', 'desc')
            ->limit($limit);

        if (isset($filters['candidate_id'])) {
            $query->whereHas('messages', function ($q) use ($filters) {
                $q->whereJsonContains('metadata->candidate_id', $filters['candidate_id']);
            });
        }

        if (isset($filters['job_id'])) {
            $query->whereHas('messages', function ($q) use ($filters) {
                $q->whereJsonContains('metadata->job_id', $filters['job_id']);
            });
        }

        if (isset($filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['search'])) {
            $searchTerm = $filters['search'];
            $query->where(function ($q) use ($searchTerm) {
                $q->where('title', 'like', "%{$searchTerm}%")
                  ->orWhereHas('messages', function ($msgQuery) use ($searchTerm) {
                      $msgQuery->where('content', 'like', "%{$searchTerm}%");
                  });
            });
        }

        return $query->get();
    }

    public function deleteConversation(int $conversationId, string $userId): bool
    {
        $conversation = ChatConversation::whereKey($conversationId)
            ->where('user_id', $userId)
            ->first();

        if ($conversation === null) {
            return false;
        }

        try {
            DB::transaction(function () use ($conversation) {
                ChatMessage::where('conversation_id', $conversation->id)->delete();
                $conversation->delete();
            });
            return true;
        } catch (\Throwable $e) {
            Log::warning('Failed to delete conversation', [
                'conversation_id' => $conversationId,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function getConversationWithMessages(int $conversationId, string $userId, int $limit): ?object
    {
        $conversation = ChatConversation::whereKey($conversationId)
            ->where('user_id', $userId)
            ->first();

        if ($conversation === null) {
            return null;
        }

        $messages = ChatMessage::where('conversation_id', $conversationId)
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->limit($limit)
            ->get()
            ->map(fn (ChatMessage $message) => [
                'role' => $message->role,
                'content' => $message->content,
                'metadata' => $message->metadata,
            ])
            ->all();

        $result = new \stdClass;
        $result->id = $conversation->id;
        $result->user_id = $conversation->user_id;
        $result->title = $conversation->title;
        $result->created_at = $conversation->created_at;
        $result->messages = $messages;

        return $result;
    }
}
