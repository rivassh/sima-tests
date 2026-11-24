<?php

namespace App\Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Chat\Http\Middleware\StreamGuardMiddleware;
use App\Modules\Chat\Contracts\CollectionRegistryInterface;
use App\Modules\Chat\Models\ChatConversation;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Services\CircuitBreaker;
use App\Modules\Chat\Services\ChatQueryService;
use App\Modules\Chat\Services\CostBudgetGuard;
use App\Modules\Chat\Services\FaqFallback;
use App\Modules\Chat\Services\LanguageDetector;
use App\Modules\Chat\Services\SecurityModerator;
use App\Modules\Chat\Services\StreamTimeout;
use App\Modules\Chat\Services\StructuredOutputValidator;
use App\Modules\Chat\Tools\ToolRegistry;
use App\Services\Talent\Crawlers\JobVisionApplicationCrawler;
use App\Services\Talent\Crawlers\JobVisionCollectionService;
use App\Services\Talent\Crawlers\JobVisionProgressTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handles chat API endpoints.
 *
 * Provides two main routes:
 *   - POST /api/v1/chat/completions – OpenAI-compatible chat completions (no collection_id).
 *   - POST /api/v1/chat/query      – Legacy RAG-based chat (with collection_id + top_k).
 */

class ChatController extends Controller
{
    protected ChatQueryService $chatService;
    protected JobVisionProgressTracker $progressTracker;

    public function __construct(ChatQueryService $chatService)
    {
        $this->chatService = $chatService;
        $this->progressTracker = app(JobVisionProgressTracker::class);
    }

    /**
     * OpenAI-compatible chat completions endpoint.
     *
     * Accepts the 1st.prmpt.hlp payload shape:
     *   { model, messages, temperature, max_tokens }
     *
     * Optionally accepts `conversation_id` so the server can keep the thread
     * and send the previous turns back with every prompt.
     *
     * Optionally accepts `tools` — OpenAI-function-tool definitions. When present,
     * the LLM may return `tool_calls` in the response; these will be executed
     * via the ToolRegistry and the conversation fed back for a final answer.
     *
     * Set query parameter `stream=true` to get a Server-Sent Events stream
     * of tool execution progress.
     *
     * @param Request $request
     * @return StreamedResponse|JsonResponse
     */
    public function completions(Request $request): StreamedResponse|JsonResponse
    {
        $request->merge([
            'messages' => $this->sanitizeMessages($request->input('messages', [])),
        ]);

        $validated = $request->validate([
            'model' => 'required|string|max:64',
            'messages' => 'required|array|max:50',
            'messages.*.role' => 'required|in:system,user,assistant',
            'messages.*.content' => 'required|string|max:4000',
            'messages.*.name' => 'sometimes|string|max:64',
            'temperature' => 'sometimes|numeric|between:0,2',
            'max_tokens' => 'sometimes|integer|between:1,8192',
            'conversation_id' => 'sometimes|integer|digits_between:1,20',
            'context_collection' => 'sometimes|string|max:64',
            'tools' => 'sometimes|array|max:10',
            'tools.*.type' => 'required|in:function',
            'tools.*.function.name' => 'required|string|max:64',
            'tools.*.function.description' => 'required|string|max:500',
            'tools.*.function.parameters' => 'required|array',
            'tools.*.function.parameters.properties' => 'sometimes|array',
            'tool_choice' => 'sometimes|in:auto,none,required',
        ]);

        $stream = $request->boolean('stream');

        if ($stream) {
            // Layer 1+2: Guard — validate request + rate limit before streaming.
            $guard = app(StreamGuardMiddleware::class);
            $guard->validateRequest($request);
            $guard->rateLimit($request);

            // Layer 5: Language detection — reject unsupported languages.
            $langDetector = app(LanguageDetector::class);
            $langError = $langDetector->enforce($request, ['persian', 'english', 'mixed']);
            if ($langError !== null) {
                return $this->streamErrorResponse($langError->getData());
            }

            // Layer 6: Security moderation — reject injection/PII/toxicity.
            $securityModerator = app(SecurityModerator::class);
            $securityModerator->enforce($request);

            // Layer 7: FAQ fallback — return static answer if matched.
            $faqFallback = app(FaqFallback::class);
            $faqMatch = $faqFallback->match($request);
            if ($faqMatch !== null) {
                return $this->streamStaticResponse($faqMatch['answer']);
            }

            // Layer 4: Circuit breaker — check before opening stream.
            $breaker = app(CircuitBreaker::class);
            if ($breaker->isOpen($validated['model'] ?? 'youse')) {
                return $this->streamErrorResponse([
                    'error' => 'circuit_breaker_open',
                    'message' => 'Service temporarily unavailable. Please retry shortly.',
                ]);
            }

            // Layer 9: Cost budget — reject before stream opens if daily token limit exceeded.
            $costGuard = app(CostBudgetGuard::class);
            $costError = $costGuard->enforce($request);
            if ($costError !== null) {
                return $this->streamErrorResponse($costError);
            }

            // Layer 3: Timeout — wrap the generator with a hard deadline.
            $timeout = app(StreamTimeout::class);

            $tools = $validated['tools'] ?? [];
            if (empty($tools) && config('chat.tools.enabled', true)) {
                $tools = app(ToolRegistry::class)->definitions();
            }

            try {
                set_time_limit(180);
                if (! empty($tools)) {
                    $streamGenerator = $this->chatService->completeWithToolsStreaming(
                        messages: $validated['messages'],
                        model: $validated['model'] ?? 'youse',
                        temperature: $validated['temperature'] ?? 0.7,
                        maxTokens: $validated['max_tokens'] ?? null,
                        tools: $tools,
                        maxToolRounds: (int) config('chat.tools.max_rounds', 5),
                        conversationId: isset($validated['conversation_id']) ? (string) $validated['conversation_id'] : null,
                        userId: $this->resolveUserId($request),
                        toolChoice: $validated['tool_choice'] ?? null,
                        contextCollection: $validated['context_collection'] ?? null,
                    );
                } else {
                    $streamGenerator = $this->chatService->completeStream(
                        messages: $validated['messages'],
                        model: $validated['model'] ?? 'youse',
                        temperature: $validated['temperature'] ?? 0.7,
                        maxTokens: $validated['max_tokens'] ?? null,
                        contextCollection: $validated['context_collection'] ?? null,
                    );
                }

                $guardedStream = $timeout->enforce($streamGenerator);

                // Layer 10: Structured Output Validator — validate tool calls before yielding.
                $structuredValidator = app(StructuredOutputValidator::class);
                $guardedStream = $structuredValidator->validate($guardedStream);

                return response()->stream(function () use ($guardedStream) {
                    foreach ($guardedStream as $event) {
                        echo "event: {$event['event']}\n";
                        echo "data: " . json_encode($event['data'], JSON_UNESCAPED_UNICODE) . "\n\n";
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                    }
                }, 200, [
                    'Content-Type' => 'text/event-stream',
                    'Cache-Control' => 'no-cache',
                    'X-Accel-Buffering' => 'no',
                ]);
            } catch (\Throwable $e) {
                return $this->streamErrorResponse([
                    'message' => $e->getMessage(),
                    'type' => 'stream_error',
                ]);
            }
        }

        if (!empty($validated['tools'] ?? null)) {
            // Layer 1+2: Guard — validate request + rate limit before streaming.
            $guard = app(StreamGuardMiddleware::class);
            $guard->validateRequest($request);
            $guard->rateLimit($request);

            // Layer 5: Language detection — reject unsupported languages.
            $langDetector = app(LanguageDetector::class);
            $langError = $langDetector->enforce($request, ['persian', 'english', 'mixed']);
            if ($langError !== null) {
                return $this->streamErrorResponse($langError->getData());
            }

            // Layer 6: Security moderation — reject injection/PII/toxicity.
            $securityModerator = app(SecurityModerator::class);
            $securityModerator->enforce($request);

            // Layer 7: FAQ fallback — return static answer if matched.
            $faqFallback = app(FaqFallback::class);
            $faqMatch = $faqFallback->match($request);
            if ($faqMatch !== null) {
                return $this->streamStaticResponse($faqMatch['answer']);
            }

            // Layer 4: Circuit breaker — check before opening stream.
            $breaker = app(CircuitBreaker::class);
            if ($breaker->isOpen($validated['model'] ?? 'youse')) {
                return $this->streamErrorResponse([
                    'error' => 'circuit_breaker_open',
                    'message' => 'Service temporarily unavailable. Please retry shortly.',
                ]);
            }

            // Layer 9: Cost budget — reject before stream opens if daily token limit exceeded.
            $costGuard = app(CostBudgetGuard::class);
            $costError = $costGuard->enforce($request);
            if ($costError !== null) {
                return $this->streamErrorResponse($costError);
            }

            // Layer 3: Timeout — wrap the generator with a hard deadline.
            $timeout = app(StreamTimeout::class);

            $tools = $validated['tools'] ?? [];
            if (empty($tools) && config('chat.tools.enabled', true)) {
                $tools = app(ToolRegistry::class)->definitions();
            }

            try {
                set_time_limit(180);
                $streamGenerator = $this->chatService->completeWithToolsStreaming(
                    messages: $validated['messages'],
                    model: $validated['model'] ?? 'youse',
                    temperature: $validated['temperature'] ?? 0.7,
                    maxTokens: $validated['max_tokens'] ?? null,
                    tools: $tools,
                    maxToolRounds: (int) config('chat.tools.max_rounds', 5),
                    conversationId: isset($validated['conversation_id']) ? (string) $validated['conversation_id'] : null,
                    userId: $this->resolveUserId($request),
                    toolChoice: $validated['tool_choice'] ?? null,
                    contextCollection: $validated['context_collection'] ?? null,
                );

                $guardedStream = $timeout->enforce($streamGenerator);

                // Layer 10: Structured Output Validator — validate tool calls before yielding.
                $structuredValidator = app(StructuredOutputValidator::class);
                $guardedStream = $structuredValidator->validate($guardedStream);

                return response()->stream(function () use ($guardedStream) {
                    foreach ($guardedStream as $event) {
                        echo "event: {$event['event']}\n";
                        echo "data: " . json_encode($event['data'], JSON_UNESCAPED_UNICODE) . "\n\n";
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                    }
                }, 200, [
                    'Content-Type' => 'text/event-stream',
                    'Cache-Control' => 'no-cache',
                    'X-Accel-Buffering' => 'no',
                ]);
            } catch (\Throwable $e) {
                return $this->streamErrorResponse([
                    'message' => $e->getMessage(),
                    'type' => 'stream_error',
                ]);
            }
        }

        // Layer 7: FAQ fallback — return static answer if matched.
            $faqFallback = app(FaqFallback::class);
            $faqMatch = $faqFallback->match($request);
            if ($faqMatch !== null) {
                return $this->streamStaticResponse($faqMatch['answer']);
            }

        return $this->chatService->complete(
            messages: $validated['messages'],
            model: $validated['model'] ?? 'youse',
            temperature: $validated['temperature'] ?? 0.7,
            maxTokens: $validated['max_tokens'] ?? null,
            conversationId: isset($validated['conversation_id']) ? (string) $validated['conversation_id'] : null,
            userId: $this->resolveUserId($request),
            contextCollection: $validated['context_collection'] ?? null,
            tools: $validated['tools'] ?? null,
            toolChoice: $validated['tool_choice'] ?? null,
        );
    }

    /**
     * Collect JobVision job posts and their applicants without invoking the LLM.
     */
    public function collectJobVisionData(
        JobVisionCollectionService $collectionService,
        JobVisionApplicationCrawler $applicationCrawler
    ): JsonResponse {
        $lock = Cache::lock('jobvision.chat_collection', 3600);

        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'in_progress' => true,
                'message' => 'یک عملیات دریافت اطلاعات در حال اجراست؛ لطفاً منتظر بمانید.',
                'data' => $this->progressTracker->snapshot(),
            ], 409);
        }

        try {
            set_time_limit(180);

            $jobPosts = $collectionService->collect();

            if (! ($jobPosts['success'] ?? false)) {
                $payload = [
                    'success' => false,
                    'message' => $jobPosts['error'] ?? 'دریافت آگهی‌های JobVision ناموفق بود.',
                    'token_expired' => $jobPosts['token_expired'] ?? false,
                ];
                $this->progressTracker->finishFailure($payload['message'], $payload);

                return response()->json($payload, 502);
            }

            $applications = $applicationCrawler->crawlAllApplications();

            if (! ($applications['success'] ?? false)) {
                $payload = [
                    'success' => false,
                    'message' => 'آگهی‌ها دریافت شدند، اما دریافت رزومه‌ها کامل نشد.',
                    'job_posts' => [
                        'count' => $jobPosts['item_count'] ?? 0,
                        'page_count' => $jobPosts['page_count'] ?? 0,
                    ],
                    'applications' => [
                        'stored' => $applications['total_stored'] ?? 0,
                        'failed' => $applications['total_failed'] ?? 0,
                    ],
                ];
                $this->progressTracker->finishFailure($payload['message'], $payload);

                return response()->json($payload, 502);
            }

            $failedApplications = (int) ($applications['total_failed'] ?? 0);
            $complete = (bool) ($jobPosts['is_complete'] ?? false) && $failedApplications === 0;

            $payload = [
                'success' => true,
                'message' => $complete
                    ? 'دریافت آگهی‌ها و رزومه‌های JobVision با موفقیت انجام شد.'
                    : 'عملیات دریافت انجام شد، اما بخشی از داده‌ها ممکن است ناقص باشد.',
                'job_posts' => [
                    'count' => $jobPosts['item_count'] ?? 0,
                    'page_count' => $jobPosts['page_count'] ?? 0,
                ],
                'applications' => [
                    'stored' => $applications['total_stored'] ?? 0,
                    'failed' => $failedApplications,
                ],
                'complete' => $complete,
            ];
            $this->progressTracker->finishSuccess($payload);

            return response()->json($payload);
        } catch (\Throwable $e) {
            $payload = [
                'success' => false,
                'message' => $e->getMessage() ?: 'دریافت داده‌های JobVision ناموفق بود.',
            ];
            $this->progressTracker->finishFailure($payload['message'], $payload);

            return response()->json($payload, 500);
        } finally {
            $lock->release();
        }
    }

    /**
     * List the authenticated user's chat conversations.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getCollectStatus(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->progressTracker->snapshot(),
        ]);
    }

    public function conversations(Request $request): JsonResponse
    {
        $userId = $this->resolveUserId($request);

        $conversations = ChatConversation::where('user_id', $userId)
            ->orderByDesc('id')
            ->limit((int) config('chat.history.max_turns', 20))
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $conversations->map(fn (ChatConversation $conversation) => [
                'id' => (int) $conversation->id,
                'slug_id' => $conversation->slug_id,
                'title' => $conversation->title,
                'message_count' => $conversation->messages()->count(),
                'last_message_at' => $conversation->messages()->max('created_at'),
                'created_at' => $conversation->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /**
     * Get the persisted message history of a single conversation.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function conversationMessages(Request $request, string $conversationId): JsonResponse
    {
        $userId = $this->resolveUserId($request);
        $conversation = ctype_digit($conversationId)
            ? ChatConversation::find((int) $conversationId)
            : ChatConversation::where('slug_id', $conversationId)->first();

        if ($conversation === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Conversation not found',
            ], 404);
        }

        // Access control: users can only read their own conversations
        if ($userId === null || (string) $conversation->user_id !== $userId) {
            return response()->json([
                'status' => 'error',
                'message' => 'Conversation not found',
            ], 404);
        }

        $messages = $conversation->messages()
            ->orderBy('created_at', 'asc')
            ->limit((int) config('chat.history.max_turns', 20))
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $messages->map(fn (ChatMessage $message) => [
                'id' => (int) $message->id,
                'conversation_id' => (int) $message->conversation_id,
                'role' => $message->role,
                'content' => $message->content,
                'metadata' => $message->metadata,
                'created_at' => $message->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /**
     * Return a streamed SSE error response.
     */
    protected function streamErrorResponse(array $data): StreamedResponse
    {
        return response()->stream(function () use ($data) {
            echo "event: error\n";
            echo "data: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Return a streamed SSE static answer response (FAQ match).
     */
    protected function streamStaticResponse(string $answer): StreamedResponse
    {
        return response()->stream(function () use ($answer) {
            echo "event: assistant_message\n";
            echo "data: " . json_encode(['content' => $answer], JSON_UNESCAPED_UNICODE) . "\n\n";
            echo "event: done\n";
            echo "data: [DONE]\n\n";
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Legacy RAG chat endpoint (cchat compatibility).
     *
     * Accepts the 2nd.prmpt.hlp payload shape:
     *   { model, messages, temperature, max_tokens, collection_id, top_k }
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function query(Request $request): JsonResponse
    {
        $request->merge([
            'messages' => $this->sanitizeMessages($request->input('messages', [])),
        ]);

        $validated = $request->validate([
            'model' => 'required|string|max:64',
            'messages' => 'required|array|max:50',
            'messages.*.role' => 'required|in:system,user,assistant',
            'messages.*.content' => 'required|string|max:4000',
            'temperature' => 'sometimes|numeric|between:0,2',
            'max_tokens' => 'sometimes|integer|between:1,8192',
            'collection_id' => 'required|string|max:64',
            'top_k' => 'sometimes|integer|between:1,100',
            'conversation_id' => 'sometimes|integer|digits_between:1,20',
        ]);

        return $this->chatService->completeWithCollection(
            messages: $validated['messages'],
            model: $validated['model'] ?? 'youse',
            collectionName: $validated['collection_id'],
            topK: $validated['top_k'],
            temperature: $validated['temperature'] ?? 0.3,
            maxTokens: $validated['max_tokens'] ?? null,
            conversationId: isset($validated['conversation_id']) ? (string) $validated['conversation_id'] : null,
            userId: $this->resolveUserId($request),
        );
    }

    /**
     * List the registered knowledge collections.
     *
     * Every collection is a searchable corpus (job posts, candidates,
     * organizational docs, HR policies, engineering standards). Clients use
     * this to offer a topic picker and to target `collection_id` on the
     * query endpoint.
     */
    public function collections(CollectionRegistryInterface $registry): JsonResponse
    {
        $items = [];

        foreach ($registry->all() as $name => $config) {
            if (($config['enabled'] ?? true) === false) {
                continue;
            }

            $items[] = [
                'id' => $name,
                'label' => (string) ($config['label'] ?? $name),
                'description' => (string) ($config['description'] ?? ''),
                'source_type' => (string) ($config['source_type'] ?? 'table'),
                'doc_type' => (string) ($config['doc_type'] ?? 'document'),
            ];
        }

        return response()->json([
            'status' => 'success',
            'data' => $items,
        ]);
    }

    /**
     * Identify the caller when the request is authenticated; guests stay null.
     */
    protected function sanitizeMessages(array $messages): array
    {
        $limit = 4000;

        return array_map(function ($message) use ($limit) {
            if (! is_array($message)) {
                return $message;
            }

            if (! array_key_exists('content', $message)) {
                return $message;
            }

            $content = (string) $message['content'];
            if (mb_strlen($content) <= $limit) {
                return $message;
            }

            $message['content'] = mb_substr($content, 0, $limit);

            return $message;
        }, array_slice($messages, 0, 50));
    }

    protected function resolveUserId(Request $request): ?string
    {
        $user = $request->user('sanctum');

        return $user?->getAuthIdentifier() !== null ? (string) $user->getAuthIdentifier() : null;
    }
}