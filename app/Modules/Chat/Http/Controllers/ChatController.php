<?php

namespace App\Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Jobs\JobVisionCrawlJob;
use App\Models\Candidate;
use App\Models\JobPost;
use App\Modules\Chat\Contracts\CollectionRegistryInterface;
use App\Modules\Chat\Contracts\StructuredResponse;
use App\Modules\Chat\Models\ChatConversation;
use App\Modules\Chat\Models\ChatError;
use App\Modules\Chat\Models\ChatGuest;
use App\Modules\Chat\Models\ChatMessage;
use App\Modules\Chat\Services\ChatQueryService;
use App\Modules\Chat\Services\CircuitBreaker;
use App\Modules\Chat\Services\CostBudgetGuard;
use App\Modules\Chat\Services\FaqFallback;
use App\Modules\Chat\Services\LanguageDetector;
use App\Modules\Chat\Services\SecurityModerator;
use App\Modules\Chat\Services\SseEventStream;
use App\Modules\Chat\Services\StreamTimeout;
use App\Modules\Chat\Services\StructuredOutputValidator;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\User as HRUser;
use App\Repositories\JobVisionTokenRepository;
use App\Services\Talent\Crawlers\JobVisionProgressTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use OpenApi\Annotations as OA;

/**
 * Handles chat API endpoints.
 *
 * Provides two main routes:
 *   - POST /api/v1/chat/completions – OpenAI-compatible chat completions (no collection_id).
 *   - POST /api/v1/chat/query      – Legacy RAG-based chat (with collection_id + top_k).
 *
 * @OA\Tag(
 *     name="Chat",
 *     description="AI chat, completions, RAG query, collections, and conversation history"
 * )
 */
class ChatController extends Controller
{
    protected ChatQueryService $chatService;

    protected JobVisionProgressTracker $progressTracker;

    protected ?string $requestId = null;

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
     * @OA\Post(
     *     path="/api/v1/chat/completions",
     *     tags={"Chat"},
     *     summary="Chat completions",
     *     description="OpenAI-compatible chat completions endpoint.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"model","messages"},
     *             @OA\Property(property="model", type="string", example="youse"),
     *             @OA\Property(
     *                 property="messages",
     *                 type="array",
     *                 @OA\Items(
     *                     type="object",
     *                     required={"role","content"},
     *                     @OA\Property(property="role", type="string", example="user", enum={"system","user","assistant"}),
     *                     @OA\Property(property="content", type="string", example="سلام، چه خبر؟"),
     *                     @OA\Property(property="name", type="string", example="assistant")
     *                 )
     *             ),
     *             @OA\Property(property="temperature", type="number", format="float", example=0.7),
     *             @OA\Property(property="max_tokens", type="integer", example=1024),
     *             @OA\Property(property="conversation_id", type="integer", example=1),
     *             @OA\Property(property="stream", type="boolean", example=false),
     *             @OA\Property(property="tools", type="array",
 *                 @OA\Items(type="object")
 *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Completion response or SSE stream",
     *         @OA\JsonContent(
     *             @OA\Property(property="model", type="string"),
     *             @OA\Property(property="choices", type="array",
     *                 @OA\Items(type="object")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=422, description="Validation error")
     * )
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
            'conversation_uuid' => 'sometimes|string|max:36',
            'guest_uuid' => 'sometimes|string|max:36',
            'message_uuid' => 'sometimes|string|max:36',
            'context_collection' => 'sometimes|string|max:64',
            'topic_slug' => 'sometimes|string|max:64',
            'tools' => 'sometimes|array|max:10',
            'tools.*.type' => 'required|in:function',
            'tools.*.function.name' => 'required|string|max:64',
            'tools.*.function.description' => 'required|string|max:500',
            'tools.*.function.parameters' => 'required|array',
            'tools.*.function.parameters.properties' => 'sometimes|array',
            'tool_choice' => 'sometimes|in:auto,none,required',
        ]);

        $this->requestId = $request->header('X-Request-ID') ?: (string) Str::uuid();

        $topicSlug = $validated['topic_slug'] ?? null;

        $conversationId = $validated['conversation_uuid'] ?? (isset($validated['conversation_id']) ? (string) $validated['conversation_id'] : null);
        $guestUuid = $validated['guest_uuid'] ?? null;
        $messageUuid = $validated['message_uuid'] ?? null;

        // Normalize UUIDs: if a caller supplies an invalid UUID (e.g. a
        // client-generated fallback like c-<ts>-<rand>), replace it with a
        // valid UUID v4 so downstream persistence never breaks.
        $normalizeUuid = function (?string $value): ?string {
            if ($value === null || $value === '') {
                return null;
            }
            if (Str::isUuid($value)) {
                return $value;
            }
            return (string) Str::uuid();
        };
        $conversationId = $normalizeUuid($conversationId);
        $guestUuid = $normalizeUuid($guestUuid);
        $messageUuid = $normalizeUuid($messageUuid);

        // Inject message_uuid into the last user message so it reaches persistence.
        $messages = $validated['messages'];
        if ($messageUuid !== null) {
            $lastUserIndex = null;
            foreach (array_keys($messages) as $i) {
                if (($messages[$i]['role'] ?? null) === 'user') {
                    $lastUserIndex = $i;
                }
            }
            if ($lastUserIndex !== null) {
                $messages[$lastUserIndex]['uuid'] = $messageUuid;
            }
        }

        $stream = $request->boolean('stream');

        // Resolve the effective tool set once; every branch below reuses it
        // instead of recomputing (registry lookups + allowlist building).
        $resolvedTools = $this->chatService->resolveTools(
            $validated['tools'] ?? null,
            $this->resolveUserId($request),
            $topicSlug
        );

        if ($stream) {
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

            $tools = $resolvedTools;

            try {
                set_time_limit(180);
                if (! empty($tools)) {
                    $streamGenerator = $this->chatService->completeWithToolsStreaming(
                        messages: $messages,
                        model: $validated['model'] ?? 'youse',
                        temperature: $validated['temperature'] ?? 0.7,
                        maxTokens: $validated['max_tokens'] ?? config('llm.max_tokens'),
                        tools: $tools,
                        maxToolRounds: (int) config('chat.tools.max_rounds', 3),
                        conversationId: $conversationId,
                        guestUuid: $guestUuid,
                        userId: $this->resolveUserId($request),
                        toolChoice: $validated['tool_choice'] ?? null,
                        contextCollection: $validated['context_collection'] ?? null,
                        topicSlug: $topicSlug,
                    );
                } else {
                    $streamGenerator = $this->chatService->completeStream(
                        messages: $messages,
                        model: $validated['model'] ?? 'youse',
                        temperature: $validated['temperature'] ?? 0.7,
                        maxTokens: $validated['max_tokens'] ?? config('llm.max_tokens'),
                        contextCollection: $validated['context_collection'] ?? null,
                        topicSlug: $topicSlug,
                        conversationId: $conversationId,
                        guestUuid: $guestUuid,
                        userId: $this->resolveUserId($request),
                    );
                }

                $guardedStream = $timeout->enforce($streamGenerator);

                // Layer 10: Structured Output Validator — validate tool calls before yielding.
                $structuredValidator = app(StructuredOutputValidator::class);
                $guardedStream = $structuredValidator->validate($guardedStream);

                return response()->stream(function () use ($guardedStream, $conversationId, $messageUuid, $validated) {
                    (new SseEventStream)->emit($guardedStream, function (\Throwable $e) use ($conversationId, $messageUuid, $validated): void {
                        Log::error('Chat stream failed mid-flight', [
                            'request_id' => $this->requestId,
                            'conversation_id' => $conversationId,
                            'message_uuid' => $messageUuid,
                            'model' => $validated['model'] ?? 'youse',
                            'exception' => $e::class,
                            'error' => $e->getMessage(),
                        ]);

                        try {
                            $this->persistError($conversationId, $messageUuid, 'stream_error', $e->getMessage(), [
                                'model' => $validated['model'] ?? 'youse',
                            ]);
                        } catch (\Throwable) {
                            // Persistence must not prevent the client receiving the error/done pair.
                        }
                    });
                }, 200, [
                    'Content-Type' => 'text/event-stream; charset=utf-8',
                    'Cache-Control' => 'no-cache',
                    'Connection' => 'keep-alive',
                    'X-Accel-Buffering' => 'no',
                    'X-Request-ID' => $this->requestId ?? '',
                ]);
            } catch (\Throwable $e) {
                Log::error('chat.stream_failed', [
                    'request_id' => $this->requestId,
                    'conversation_id' => $conversationId,
                    'message_uuid' => $messageUuid,
                    'model' => $validated['model'] ?? 'youse',
                    'exception' => $e::class,
                    'error' => $e->getMessage(),
                ]);
                $this->persistError($conversationId, $messageUuid, 'stream_error', $e->getMessage(), [
                    'model' => $validated['model'] ?? 'youse',
                ]);
                return $this->streamErrorResponse([
                    'message' => $e->getMessage(),
                    'type' => 'stream_error',
                ]);
            }
        }

        if (! empty($resolvedTools)) {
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

            $tools = $resolvedTools;

            if (empty($tools)) {
                try {
                    return $this->chatService->complete(
                        messages: $messages,
                        model: $validated['model'] ?? 'youse',
                        temperature: $validated['temperature'] ?? 0.7,
                        maxTokens: $validated['max_tokens'] ?? config('llm.max_tokens'),
                        conversationId: $conversationId,
                        guestUuid: $guestUuid,
                        userId: $this->resolveUserId($request),
                        contextCollection: $validated['context_collection'] ?? null,
                        topicSlug: $topicSlug,
                    );
                } catch (\Throwable $e) {
                    $this->persistError($conversationId, $messageUuid, 'complete_error', $e->getMessage(), [
                        'model' => $validated['model'] ?? 'youse',
                    ]);
                    return response()->json([
                        'status' => 'error',
                        'message' => $e->getMessage(),
                        'type' => 'complete_error',
                    ], 500);
                }
            }

                try {
                    set_time_limit(180);

$response = $this->chatService->completeWithTools(
                        messages: $validated['messages'],
                        model: $validated['model'] ?? 'youse',
                        temperature: $validated['temperature'] ?? 0.7,
                        maxTokens: $validated['max_tokens'] ?? config('llm.max_tokens'),
                        tools: $tools,
                        maxToolRounds: (int) config('chat.tools.max_rounds', 3),
                        conversationId: $conversationId,
                        guestUuid: $guestUuid,
                        userId: $this->resolveUserId($request),
                        toolChoice: $validated['tool_choice'] ?? null,
                        contextCollection: $validated['context_collection'] ?? null,
                        topicSlug: $topicSlug,
                    );

                    // Record estimated token usage against the daily budget.
                    $costGuard->recordUsage($request, $costGuard->estimateTokens($request));

                    return $response;
                } catch (\Throwable $e) {
                $this->persistError($conversationId, $messageUuid, 'tool_error', $e->getMessage(), [
                    'model' => $validated['model'] ?? 'youse',
                ]);
                return response()->json([
                    'status' => 'error',
                    'message' => $e->getMessage(),
                    'type' => 'tool_error',
                ], 500);
            }
        }

        // Reached only when no tools are resolved (the tools branch above
        // returns for every other case). Apply the same pre-flight guard stack
        // as the streaming and tools paths so the default non-streaming path is
        // not a bypass for rate limiting, language, moderation, circuit
        // breaking, or cost budgeting.
        // Layer 5: Language detection — reject unsupported languages.
        $langDetector = app(LanguageDetector::class);
        $langError = $langDetector->enforce($request, ['persian', 'english', 'mixed']);
        if ($langError !== null) {
            return $this->streamErrorResponse($langError->getData());
        }

        // Layer 6: Security moderation — reject injection/PII/toxicity.
        $securityModerator = app(SecurityModerator::class);
        $securityModerator->enforce($request);

        // Layer 4: Circuit breaker.
        $breaker = app(CircuitBreaker::class);
        if ($breaker->isOpen($validated['model'] ?? 'youse')) {
            return $this->streamErrorResponse([
                'error' => 'circuit_breaker_open',
                'message' => 'Service temporarily unavailable. Please retry shortly.',
            ]);
        }

        // Layer 9: Cost budget — reject if daily token limit exceeded.
        $costGuard = app(CostBudgetGuard::class);
        $costError = $costGuard->enforce($request);
        if ($costError !== null) {
            return $this->streamErrorResponse($costError);
        }

        // Layer 7: FAQ fallback — return static answer if matched.
        $faqFallback = app(FaqFallback::class);
        $faqMatch = $faqFallback->match($request);
        if ($faqMatch !== null) {
            return $this->streamStaticResponse($faqMatch['answer']);
        }

$response = $this->chatService->complete(
            messages: $validated['messages'],
            model: $validated['model'] ?? 'youse',
            temperature: $validated['temperature'] ?? 0.7,
            maxTokens: $validated['max_tokens'] ?? config('llm.max_tokens'),
            conversationId: $conversationId,
            guestUuid: $guestUuid,
            userId: $this->resolveUserId($request),
            contextCollection: $validated['context_collection'] ?? null,
            tools: $validated['tools'] ?? null,
            toolChoice: $validated['tool_choice'] ?? null,
            topicSlug: $topicSlug,
        );

        // Record estimated token usage against the daily budget.
        $costGuard->recordUsage($request, $costGuard->estimateTokens($request));

        return $response;
    }

    /**
     * Collect JobVision job posts and their applicants without invoking the LLM.
     *
     * This method now dispatches a queued job instead of running synchronously,
     * preventing HTTP timeouts and allowing the UI to poll for progress.
     *
     * @OA\Post(
     *     path="/api/v1/chat/collect",
     *     tags={"Chat"},
     *     summary="Collect JobVision data",
     *     description="Dispatch a JobVision data collection job to the queue.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Collection dispatched",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="data", type="object")
     *         )
     *     )
     * )
     */
    public function collectJobVisionData(): JsonResponse
    {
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
            // Mark as running immediately so UI can show progress
            $this->progressTracker->start();

            // Dispatch the job to the queue
            JobVisionCrawlJob::dispatch();

            // Release the lock immediately - the job will acquire its own lock if needed
            $lock->release();

            return response()->json([
                'success' => true,
                'message' => 'عملیات دریافت اطلاعات در صف اجرا قرار گرفت. لطفاً منتظر بمانید...',
                'data' => $this->progressTracker->snapshot(),
            ]);
        } catch (\Throwable $e) {
            $lock->release();
            $this->progressTracker->finishFailure($e->getMessage(), []);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'خطا در ارسال عملیات به صف.',
            ], 500);
        }
    }

    /**
     * Get JobVision collection progress status.
     *
     * Returns the current snapshot of an in-flight JobVision data collection
     * job: {current, total, remaining}. Used by the chat UI to poll progress
     * while the user waits for completion.
     *
     * @OA\Get(
     *     path="/api/v1/chat/collect/status",
     *     tags={"Chat"},
     *     summary="JobVision collection progress",
     *     description="Return the current snapshot of an in-flight JobVision data collection job.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Collection progress snapshot",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="current", type="integer"),
     *                 @OA\Property(property="total", type="integer"),
     *                 @OA\Property(property="remaining", type="integer")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function getCollectStatus(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->progressTracker->snapshot(),
        ]);
    }

    /**
     * Deterministic, LLM-free snapshot of the tables the assistant answers from.
     *
     * Powers the chat UI stat chips: candidate counts (the `candidates` corpus
     * the assistant retrieves from), job-post counts, and HR counts (departments
     * and employees that are synced into the HR tables). Also reports the most
     * recent sync timestamp so the user can spot a stale dataset and trigger a
     * re-sync.
     *
     * @OA\Get(
     *     path="/api/v1/chat/stats",
     *     tags={"Chat"},
     *     summary="Chat stats",
     *     description="Deterministic, LLM-free snapshot of the tables the assistant answers from.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Chat stats",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property="candidates",
     *                     type="object",
     *                     @OA\Property(property="total", type="integer"),
     *                     @OA\Property(property="applied", type="integer"),
     *                     @OA\Property(property="shortlisted", type="integer"),
     *                     @OA\Property(property="hired", type="integer")
     *                 ),
     *                 @OA\Property(
     *                     property="job_posts",
     *                     type="object",
     *                     @OA\Property(property="total", type="integer"),
     *                     @OA\Property(property="active", type="integer")
     *                 ),
     *                 @OA\Property(
     *                     property="hr",
     *                     type="object",
     *                     @OA\Property(property="employees_total", type="integer"),
     *                     @OA\Property(property="employees_active", type="integer"),
     *                     @OA\Property(property="departments", type="integer")
     *                 ),
     *                 @OA\Property(property="last_sync_at", type="string", format="date-time")
     *             )
     *         )
     *     )
     * )
     */
    public function stats(): JsonResponse
    {
        $candidateTotal = Candidate::count();
        $candidateApplied = Candidate::where('status', 'applied')->count();
        $candidateShortlisted = Candidate::where('status', 'shortlisted')->count();
        $candidateHired = Candidate::where('status', 'hired')->count();

        $jobPostTotal = JobPost::count();
        $jobPostActive = JobPost::where('status', 'active')->count();

        $employeeTotal = HRUser::count();
        $employeeActive = HRUser::where('status', 'active')->count();
        $departmentCount = Department::count();

        $lastSync = collect([
            Candidate::max('updated_at'),
            JobPost::max('updated_at'),
            HRUser::max('updated_at'),
            Department::max('updated_at'),
        ])->filter()->max();

        return response()->json([
            'success' => true,
            'data' => [
                'candidates' => [
                    'total' => $candidateTotal,
                    'applied' => $candidateApplied,
                    'shortlisted' => $candidateShortlisted,
                    'hired' => $candidateHired,
                ],
                'job_posts' => [
                    'total' => $jobPostTotal,
                    'active' => $jobPostActive,
                ],
                'hr' => [
                    'employees_total' => $employeeTotal,
                    'employees_active' => $employeeActive,
                    'departments' => $departmentCount,
                ],
                'last_sync_at' => $lastSync ? Carbon::parse($lastSync)->toIso8601String() : null,
            ],
        ]);
    }

    /**
     * Store/refresh the JobVision employer API bearer token submitted from the chat UI.
     *
     * The token is validated (JWT `exp`) and persisted in the cache-backed token
     * repository so the crawler can resume collection without a terminal session.
     *
     * @OA\Post(
     *     path="/api/v1/chat/jobvision/token",
     *     tags={"Chat"},
     *     summary="Store JobVision token",
     *     description="Store/refresh the JobVision employer API bearer token submitted from the chat UI.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"token"},
     *             @OA\Property(property="token", type="string", example="eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Token stored successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="expires_in_seconds", type="integer")
     *         )
     *     ),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function storeJobVisionToken(Request $request, JobVisionTokenRepository $tokenRepository): JsonResponse
    {
        $validated = $request->validate([
            'token' => 'required|string',
        ]);

        try {
            $tokenRepository->setToken($validated['token']);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $remaining = $tokenRepository->getTokenRemainingTime();

        return response()->json([
            'success' => true,
            'message' => 'توکن JobVision با موفقیت ذخیره شد.',
            'expires_in_seconds' => $remaining,
        ]);
    }

    public function conversations(Request $request): JsonResponse
    {
        $userId = $this->resolveUserId($request);

        // Eager-load per-conversation aggregates to avoid an N+1 (one COUNT and
        // one MAX query per conversation).
        $conversations = ChatConversation::where('user_id', $userId)
            ->withCount('messages')
            ->withMax('messages', 'created_at')
            ->orderByDesc('id')
            ->limit((int) config('chat.history.max_turns', 20))
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $conversations->map(fn (ChatConversation $conversation) => [
                'id' => (int) $conversation->id,
                'slug_id' => $conversation->slug_id,
                'title' => $conversation->title,
                'message_count' => (int) $conversation->messages_count,
                'last_message_at' => $conversation->messages_max_created_at,
                'created_at' => $conversation->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /**
     * Get the persisted message history of a single conversation.
     *
     * @OA\Get(
     *     path="/api/v1/chat/conversations/{conversationId}",
     *     tags={"Chat"},
     *     summary="Conversation messages",
     *     description="Return the persisted message history of a single conversation.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="conversationId",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string", example="550e8400-e29b-41d4-a716-446655440000")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Conversation messages",
     *         @OA\JsonContent(
     *             @OA\Property(property="status", type="string", example="success"),
     *             @OA\Property(property="data", type="array",
     *                 @OA\Items(type="object")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=404, description="Conversation not found")
     * )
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

        // Access control: users can only read their own conversations.
        // Guest-created conversations (user_id is null) are readable by slug_id
        // so a guest can reload their chat across page reloads. When the
        // conversation is bound to a guest_uuid, the caller must present the
        // matching guest_uuid (query param or header) — this mirrors the
        // resume path in DatabaseConversationRepository and stops one guest
        // from reading another guest's thread by slug alone. Legacy guest
        // conversations with a null guest_uuid remain readable by slug.
        if ($userId === null) {
            if ($conversation->user_id !== null) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Conversation not found',
                ], 404);
            }

            if ($conversation->guest_uuid !== null) {
                $providedGuestUuid = $request->input('guest_uuid')
                    ?? $request->header('X-Chat-Guest-Uuid');

                if ($providedGuestUuid === null || (string) $providedGuestUuid !== (string) $conversation->guest_uuid) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Conversation not found',
                    ], 404);
                }
            }
        } elseif ((string) $conversation->user_id !== $userId) {
            return response()->json([
                'status' => 'error',
                'message' => 'Conversation not found',
            ], 404);
        }

        // Return the most recent turns (oldest-first) so a long conversation
        // shows its latest messages rather than the first N. Ordering desc +
        // limit + reverse mirrors DatabaseConversationRepository::recentMessages.
        $messages = $conversation->messages()
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->limit((int) config('chat.history.max_turns', 20))
            ->get()
            ->reverse()
            ->values();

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
    protected function streamErrorResponse(mixed $data): StreamedResponse
    {
        $payload = $this->normalizeErrorData($data);
        $payload['request_id'] = $this->requestId;

        Log::warning('chat.stream_error_response', [
            'request_id' => $this->requestId,
            'error' => $payload,
        ]);

        return response()->stream(function () use ($payload) {
            echo "event: error\n";
            echo 'data: '.json_encode($payload, JSON_UNESCAPED_UNICODE)."\n\n";
            echo "event: done\n";
            echo 'data: '.json_encode(['message' => '[DONE]'])."\n\n";
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'X-Request-ID' => $this->requestId ?? '',
        ]);
    }

    private function normalizeErrorData(mixed $data): array
    {
        if (is_array($data)) {
            return $data;
        }

        if (is_object($data)) {
            $encoded = json_encode($data);

            return json_decode($encoded === false ? '{}' : $encoded, true) ?? [];
        }

        if (is_string($data)) {
            $decoded = json_decode($data, true);

            return is_array($decoded) ? $decoded : ['message' => $data];
        }

        return ['message' => (string) $data];
    }

    /**
     * Return a streamed SSE static answer response (FAQ match).
     */
    protected function streamStaticResponse(string $answer): StreamedResponse
    {
        return response()->stream(function () use ($answer) {
            echo "event: assistant_message\n";
            echo 'data: '.json_encode([
                'content' => $answer,
                'structured' => StructuredResponse::fromFinalAnswer($answer),
            ], JSON_UNESCAPED_UNICODE)."\n\n";
            echo "event: done\n";
            echo 'data: '.json_encode(['message' => '[DONE]'])."\n\n";
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'X-Request-ID' => $this->requestId ?? '',
        ]);
    }

    /**
     * Legacy RAG chat endpoint (cchat compatibility).
     *
     * Accepts the 2nd.prmpt.hlp payload shape:
     *   { model, messages, temperature, max_tokens, collection_id, top_k }
     *
     * @OA\Post(
     *     path="/api/v1/chat/query",
     *     tags={"Chat"},
     *     summary="RAG chat query",
     *     description="Legacy RAG-based chat endpoint with collection_id + top_k.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"model","messages","collection_id"},
     *             @OA\Property(property="model", type="string", example="youse"),
     *             @OA\Property(
     *                 property="messages",
     *                 type="array",
     *                 @OA\Items(
     *                     type="object",
     *                     required={"role","content"},
     *                     @OA\Property(property="role", type="string", example="user"),
     *                     @OA\Property(property="content", type="string", example="سلام")
     *                 )
     *             ),
     *             @OA\Property(property="collection_id", type="string", example="job_posts"),
     *             @OA\Property(property="top_k", type="integer", example=5),
     *             @OA\Property(property="temperature", type="number", format="float", example=0.3),
     *             @OA\Property(property="max_tokens", type="integer", example=1024)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="RAG completion response",
     *         @OA\JsonContent(
     *             @OA\Property(property="model", type="string"),
     *             @OA\Property(property="choices", type="array",
     *                 @OA\Items(type="object")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=422, description="Validation error")
     * )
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
            topK: $validated['top_k'] ?? 5,
            temperature: $validated['temperature'] ?? 0.3,
            maxTokens: $validated['max_tokens'] ?? config('llm.max_tokens'),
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
     *
     * @OA\Get(
     *     path="/api/v1/chat/collections",
     *     tags={"Chat"},
     *     summary="List knowledge collections",
     *     description="Return the registered knowledge collections available for RAG-grounded queries.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Collections list",
     *         @OA\JsonContent(
     *             @OA\Property(property="status", type="string", example="success"),
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(
     *                     type="object",
     *                     @OA\Property(property="id", type="string", example="job_posts"),
     *                     @OA\Property(property="label", type="string", example="Job Posts"),
     *                     @OA\Property(property="description", type="string"),
     *                     @OA\Property(property="source_type", type="string", example="table"),
     *                     @OA\Property(property="doc_type", type="string", example="document")
     *                 )
     *             )
     *         )
     *     )
     * )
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
     * Create a new conversation thread and return its identifiers.
     *
     * Returns both the integer `id` (for persistence via `conversation_id`)
     * and the `slug_id` (UUID used for URL routing and localStorage keys).
     * Guests create conversations with `user_id` = null.
     *
     * @OA\Post(
     *     path="/api/v1/chat/conversations",
     *     tags={"Chat"},
     *     summary="Create conversation",
     *     description="Create a new chat conversation thread and return its id and slug_id.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Conversation created",
     *         @OA\JsonContent(
     *             @OA\Property(property="status", type="string", example="success"),
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="slug_id", type="string", example="550e8400-e29b-41d4-a716-446655440000"),
     *                 @OA\Property(property="created_at", type="string", format="date-time")
     *             )
     *         )
     *     )
     * )
     */
    public function createConversation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'guest_uuid' => 'sometimes|string|max:36',
        ]);

        $guestUuid = $validated['guest_uuid'] ?? null;
        if ($guestUuid !== null && ! Str::isUuid($guestUuid)) {
            $guestUuid = (string) Str::uuid();
        }

        $conversation = ChatConversation::create([
            'user_id' => $this->resolveUserId($request),
            'guest_uuid' => $guestUuid,
            'title' => null,
        ]);

        if ($guestUuid !== null) {
            ChatGuest::firstOrCreate(['uuid' => $guestUuid]);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => (int) $conversation->id,
                'slug_id' => $conversation->slug_id,
                'guest_uuid' => $conversation->guest_uuid,
                'created_at' => $conversation->created_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Identify the caller when the request is authenticated; guests stay null.
     */
    protected function sanitizeMessages(array $messages): array
    {
        $limit = 4000;

        $messages = array_map(function ($message) use ($limit) {
            if (! is_array($message)) {
                return $message;
            }

            if (! array_key_exists('content', $message)) {
                return $message;
            }

            $content = (string) $message['content'];
            $content = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $content) ?? $content;

            if (mb_strlen($content) <= $limit) {
                $message['content'] = $content;

                return $message;
            }

            $message['content'] = mb_substr($content, 0, $limit);

            return $message;
        }, array_slice($messages, 0, 50));

        // Drop empty-content messages (e.g. the client's streaming assistant
        // placeholder) so required-content validation does not reject the turn.
        return array_values(array_filter($messages, static function ($message) {
            if (! is_array($message) || ! array_key_exists('content', $message)) {
                return true;
            }

            return trim((string) $message['content']) !== '';
        }));
    }

    protected function resolveUserId(Request $request): ?string
    {
        $user = $request->user('sanctum');

        return $user?->getAuthIdentifier() !== null ? (string) $user->getAuthIdentifier() : null;
    }

    /**
     * Persist a chat error row linked to a conversation (by slug_id) and/or message UUID.
     */
    protected function persistError(?string $conversationId, ?string $messageUuid, string $code, string $message, array $metadata = []): void
    {
        try {
            $conversationUuid = null;
            if ($conversationId !== null && $conversationId !== '') {
                if (ctype_digit($conversationId)) {
                    $conversationUuid = ChatConversation::find((int) $conversationId)?->slug_id;
                } else {
                    $conversation = ChatConversation::where('slug_id', $conversationId)->first();
                    $conversationUuid = $conversation?->slug_id;
                }
            }

            $error = ChatError::create([
                'uuid' => (string) Str::uuid(),
                'conversation_id' => $conversationUuid,
                'message_uuid' => $messageUuid,
                'code' => $code,
                'message' => $message,
                'metadata' => $metadata ?: null,
            ]);

            if ($messageUuid !== null) {
                ChatMessage::where('uuid', $messageUuid)
                    ->update(['error_uuid' => $error->uuid]);
            }
        } catch (\Throwable $e) {
            // Error persistence must never mask or break the original failure.
            Log::warning('Failed to persist chat error', [
                'code' => $code,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function setTopic(Request $request): JsonResponse
    {
        $request->validate(['topic_slug' => 'required|string']);
        session(['chat_topic' => $request->input('topic_slug')]);
        return response()->json(['ok' => true]);
    }
}
