<?php

namespace App\Modules\Chat\Services;

use App\Jobs\LearningEvent;
use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Models\ChatConversation;
use App\Modules\Chat\Services\ToolChainService;
use App\Modules\Chat\Tools\ToolAuthorizationException;
use App\Modules\Chat\Tools\ToolRegistry;
use App\Modules\Chat\Tools\ToolValidationException;
use App\Modules\Chat\Tools\UnknownToolException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Orchestrates chat queries: intent parsing, RAG retrieval, system prompt
 * building, LLM call, and response formatting.
 *
 * Mirrors cchat's ChatQueryService::query() flow:
 *   parseIntent() -> deterministic match / LLM path
 *   LlmService::complete() -> OpenWebUIProvider::complete()
 *
 * Conversation history is handled by ConversationHistoryService: every prompt
 * carries the previous turns, and both the question and the answer are
 * persisted so the next turn can be grounded in them.
 *
 * The system prompt is assembled server-side by PromptBuilder from
 * database-stored base + topic templates based on the LLM-classified intent,
 * replacing the previously frontend-owned SYSTEM_PROMPT.
 */
class ChatQueryService
{
    protected ChatProviderInterface $llmProvider;

    protected IntentParser $intentParser;

    protected LLMClassifier $llmClassifier;

    protected PromptBuilder $promptBuilder;

    protected RagRetrieverInterface $retriever;

    protected ConversationHistoryService $history;

    protected ToolRegistry $toolRegistry;

    protected TopicRegistry $topicRegistry;

    protected DomainRegistry $domainRegistry;

    protected ChatObservability $observability;

    protected ToolSanitizer $sanitizer;

    protected ReasoningGuard $reasoningGuard;

    protected ?ToolChainService $toolChainService;

    /**
     * Which knowledge collection grounded the last answer, and how many
     * chunks it contributed. Surfaced in the response as `sources` so the
     * client can show which corpus the answer came from.
     *
     * @var array{collection: ?string, chunks: int}
     */
    protected array $grounding = ['collection' => null, 'chunks' => 0];

    /**
     * The collection resolved for this turn (from context_collection param
     * or topic default). Used to force retrieve_context to search the
     * correct corpus instead of letting the LLM pick an arbitrary one.
     */
    protected ?string $resolvedContextCollection = null;

    /**
     * Per-turn debug trace (request, retrieval, tools, response). Populated
     * only when config('chat.debug.trace_enabled') is true.
     *
     * @var array{
     *     request: array{endpoint: string, model: string, context_collection: ?string, message_count: int, user_message: ?string},
     *     retrieval: array{collection: ?string, chunks_found: int, chunks_used: int},
     *     tools: array<int, array{name: string, arguments: array, result_chunks: int, latency_ms: float, error: ?string}>,
     *     response: array{content_length: int, content: string, sources: array, raw: array|null, error: ?string},
     *     enabled: bool
     * }
     */
    protected array $trace = [
        'request' => [],
        'retrieval' => [],
        'tools' => [],
        'response' => [],
        'enabled' => false,
    ];

    public function __construct(
        ChatProviderInterface $llmProvider,
        IntentParser $intentParser,
        LLMClassifier $llmClassifier,
        PromptBuilder $promptBuilder,
        RagRetrieverInterface $retriever,
        ConversationHistoryService $history,
        ToolRegistry $toolRegistry,
        TopicRegistry $topicRegistry,
        DomainRegistry $domainRegistry,
        ?ChatObservability $observability = null,
        ?ToolSanitizer $sanitizer = null,
        ?ReasoningGuard $reasoningGuard = null,
        ?ToolChainService $toolChainService = null
    ) {
        $this->llmProvider = $llmProvider;
        $this->intentParser = $intentParser;
        $this->llmClassifier = $llmClassifier;
        $this->promptBuilder = $promptBuilder;
        $this->retriever = $retriever;
        $this->history = $history;
        $this->toolRegistry = $toolRegistry;
        $this->topicRegistry = $topicRegistry;
        $this->domainRegistry = $domainRegistry;
        $this->observability = $observability ?? app(ChatObservability::class);
        $this->sanitizer = $sanitizer ?? app(ToolSanitizer::class);
        $this->reasoningGuard = $reasoningGuard ?? app(ReasoningGuard::class);
        $this->toolChainService = $toolChainService;
    }

    /**
     * Get the per-turn debug trace (only populated when trace_enabled is true).
     *
     * @return array{request: array, retrieval: array, tools: array, response: array, enabled: bool}
     */
    public function getTrace(): array
    {
        return $this->trace;
    }

    /**
     * Build the allowed_tools array for the current request.
     *
     * Intersection of:
     * - Topic allowlist (from DB topics table, fallback to config)
     * - Provider-selected tools (from DomainProvider::registerTools)
     * - User/org permissions (future extension)
     *
     * @param  string|null  $topicSlug  The user-selected topic slug. Falls back
     *                                  to the first enabled topic when null.
     * @param  array|null  $explicitTools  If provided, intersect with these
     * @return array<int, string>
     */
    protected function buildAllowedTools(?string $topicSlug = null, ?string $userId = null, ?array $explicitTools = null, ?ChatConversation $conversation = null): array
    {
        // Resolve the topic allowlist from the user-selected topic. Fall back
        // to the conversation's stored initial topic, then to the first
        // enabled topic only when neither is available (legacy callers).
        // Never leak tools from a topic the user did not select.
        $slug = $this->resolveEffectiveTopic($topicSlug, $conversation);
        $topic = $this->topicRegistry->get($slug);
        $topicTools = $topic['allowed_tools'] ?? [];

        if (! is_array($topicTools)) {
            $topicTools = [];
        }

        // Public/general tools (e.g. final_answer) are always allowed for
        // every topic, regardless of the topic allowlist.
        $publicTools = (array) config('chat.tools.public', []);

        // A topic with an empty/missing allowlist exposes only public tools.
        // Never fall back to the full registry or to another topic's config.
        $allowedTools = array_values(array_unique(array_merge($topicTools, $publicTools)));

        // If explicit tools provided (e.g., from client request), intersect with them
        if ($explicitTools !== null) {
            $allowedTools = array_values(array_intersect($allowedTools, $explicitTools));
        }

        // Domain provider tools are already registered in ToolRegistry.
        // ToolRegistry::definitions()/call() enforce allowed_tools from the
        // auth context, so the exported/executable set is the intersection of
        // the topic allowlist + public tools and registered tools.

        return array_values(array_unique($allowedTools));
    }

    /**
     * Handle a chat completion request with native tool-calling support.
     *
     * When $tools is provided, the LLM may return `tool_calls` in the
     * response. Each tool call is executed against the ToolRegistry, the
     * result is appended to the conversation, and the LLM is called again
     * for a final answer. This repeats up to $maxToolRounds times.
     *
     * @param  array  $messages  Array of message objects (each with role, content, name).
     * @param  string  $model  Optional model name.
     * @param  float  $temperature  Optional temperature.
     * @param  int|null  $maxTokens  Optional max tokens.
     * @param  array  $tools  Array of OpenAI-function-tool definitions.
     * @param  int  $maxToolRounds  Maximum number of tool-call round trips (default 3).
     * @param  string|null  $toolChoice  Optional tool_choice directive for the first round.
     */
    public function completeWithTools(array $messages, string $model, float $temperature, ?int $maxTokens, array $tools, int $maxToolRounds = 3, ?string $conversationId = null, ?string $userId = null, ?string $toolChoice = null, ?string $contextCollection = null, ?string $topicSlug = null, ?string $guestUuid = null): JsonResponse
    {
        $traceId = $this->observability->generateTraceId();
        $maxToolRounds = max(1, $maxToolRounds);
        $maxValidationAttempts = max(0, (int) config('chat.tools.max_validation_attempts', 2));

        $conversation = $this->history->resolveConversation($conversationId, $userId, $guestUuid);
        try {
            $this->enforceTopicPersistence($topicSlug, $conversation);
        } catch (\JsonException $e) {
            return response()->json([
                'status' => 'error',
                'error' => 'topic_switch_forbidden',
                'message' => $e->getMessage(),
            ], 400);
        }
        $stored = $this->history->recentMessages((int) $conversation->id);
        $messages = $this->history->merge($messages, $stored);

        $spanId = $this->observability->generateSpanId();

        $this->observability->emit('chat.turn.start', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'conversation_id' => (int) $conversation->id,
            'user_id' => $userId,
            'model' => $model,
            'tool_count' => count($tools),
            'tool_names' => array_column($tools, 'function.name'),
        ]);

        // The intent decides which knowledge collection grounds the answer, so
        // a question about a candidate reaches the `candidates` corpus instead
        // of always hitting job posts. The LLM classifier drives intent, with
        // the deterministic IntentParser as a fallback.
        $intent = $this->llmClassifier->classify($messages);
        $intentName = $intent['intent'] ?? 'chat';

        // Assemble the system prompt server-side from the base + topic
        // templates, replacing any client-supplied system message, so the
        // frontend no longer owns the prompt.
        $messages = $this->injectSystemPrompt($messages, $intentName, $intent, $topicSlug, $conversation);

        // Obvious greetings/chit-chat/metadata turns do not need a tool call.
        // This is deliberately conservative: only short, explicit social or
        // capability questions are classified here. An explicit
        // tool_choice=required must never be silently bypassed.
        if ($toolChoice !== 'required' && $this->isObviousNoToolRequest($messages)) {
            return $this->completeNoToolTurn(
                messages: $messages,
                stored: $stored,
                conversation: $conversation,
                intent: $intent,
                model: $model,
                temperature: $temperature,
                maxTokens: $maxTokens,
                traceId: $traceId,
                spanId: $spanId,
                userId: $userId,
                topicSlug: $topicSlug,
            );
        }

        // Build allowed_tools for this request
        $allowedTools = $this->buildAllowedTools($topicSlug, $userId, null, $conversation);
        $authContext = ['user_id' => $userId, 'allowed_tools' => $allowedTools];

        // Check if intent is handled by a domain provider
        $provider = $this->domainRegistry->providerForIntent($intentName);
        if ($provider !== null) {
            $profile = $provider->resolveProfile($intentName, $messages);
            $toolCall = $provider->suggestToolCall($intentName, $messages, $profile);

            // A deterministic suggestion is only executed when the topic
            // actually allows the tool; otherwise the turn falls through to
            // the regular (RAG-grounded) answer instead of a hard 403.
            if ($toolCall !== null
                && $this->toolRegistry->isEnabled($toolCall['name'])
                && in_array($toolCall['name'], $allowedTools, true)) {
                try {
                    $result = $this->toolRegistry->call($toolCall['name'], $toolCall['arguments'], $authContext);
                } catch (ToolAuthorizationException $e) {
                    return response()->json([
                        'status' => 'error',
                        'error' => 'tool_unauthorized',
                        'message' => $e->getMessage(),
                    ], 403);
                } catch (\Throwable $e) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Tool execution failed: '.$e->getMessage(),
                    ], 500);
                }

                $answer = $this->formatDomainToolResult($provider->domain(), $intentName, $profile, $result);
                $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);

                $this->persistAssistant($messages, $stored, $conversation, $sanitizedAnswer, $finalAnswerResult, [
                    'intent' => $intentName,
                    'channel' => 'completions',
                    'matched_profile' => $profile['profile']['title'] ?? null,
                    'content_format' => 'markdown',
                    'tool_rounds' => 0,
                ]);
                $this->history->saveContext((int) $conversation->id, [
                    'last_intent' => $intentName,
                    'last_tool' => $toolCall['name'],
                    'tool_rounds' => 0,
                    'updated_at' => now()->toIso8601String(),
                ]);

                $this->observability->emit('chat.turn.end', [
                    'trace_id' => $traceId,
                    'span_id' => $spanId,
                    'status' => 'success',
                    'tool_rounds' => 0,
                    'model' => $model,
                    'validation_outcome' => 'not_required',
                ]);

                return $this->formatResponse([
                    'choices' => [[
                        'message' => ['content' => $sanitizedAnswer],
                        'finish_reason' => 'stop',
                    ]],
                ], $model, (int) $conversation->id);
            }
        }

        // Deterministic job-post intents (not handled by domain providers)
        $jobPostResponse = $this->tryDeterministicJobPostResponse($intent, $messages, $topicSlug);
        if ($jobPostResponse !== null) {
            $answer = $jobPostResponse['answer'];
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
            $this->persistAssistant($messages, $stored, $conversation, $sanitizedAnswer, $finalAnswerResult, array_merge([
                'intent' => $intentName,
                'channel' => 'completions',
                'content_format' => 'markdown',
            ], $jobPostResponse['meta'] ?? []));
            $this->grounding = ['collection' => $intent['collection'] ?? 'jobvision-chat', 'chunks' => 0];

            return $this->formatResponse([
                'choices' => [[
                    'message' => ['content' => $sanitizedAnswer],
                    'finish_reason' => 'stop',
                ]],
            ], $model, (int) $conversation->id);
        }

        // For deterministic job intents where the stored-data responder did not
        // match, fall back to plain completion without tools to avoid
        // unnecessary tool-calling loops that exhaust the round budget.
        if ($this->isJobIntent($intentName)) {
            return $this->completeWithoutToolsTurn(
                $messages, $stored, $conversation, $intent, $contextCollection,
                $model, $temperature, $maxTokens, $traceId, $spanId, $userId
            );
        }

        $contextCollection = $contextCollection ?? $this->topicRegistry->resolveCollection($topicSlug ?? $this->topicRegistry->firstEnabledSlug(), [], null);
        $this->resolvedContextCollection = $contextCollection;

        // Ground the prompt with retrieved knowledge BEFORE the tool loop, so
        // a tool-calling turn still sees the same context a plain turn does.
        $enhancedMessages = $this->groundWithContext($messages, $contextCollection, $intentName, $topicSlug);

        try {
            $start = microtime(true);
            $response = $this->llmProvider->completeWithTools($enhancedMessages, $tools, $model, $temperature, $maxTokens, $toolChoice);
            $providerLatency = microtime(true) - $start;

            $this->observability->emit('chat.provider.response', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'model' => $model,
                'provider' => 'mimo',
                'latency_ms' => (int) ($providerLatency * 1000),
                'prompt_tokens' => $response['usage']['prompt_tokens'] ?? null,
                'completion_tokens' => $response['usage']['completion_tokens'] ?? null,
                'total_tokens' => $response['usage']['total_tokens'] ?? null,
                'has_tool_calls' => isset($response['choices'][0]['message']['tool_calls']),
            ]);
        } catch (\Throwable $e) {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'provider_error',
                'model' => $model,
                'error_type' => get_class($e),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to process chat completion: '.$e->getMessage(),
                'error_type' => get_class($e),
            ], 500);
        }

        $round = 0;
        $executedToolCalls = [];
        $validationFailures = 0;
        $terminalError = null;
        $lastToolName = null;
        $lastValidationOutcome = 'not_required';
        $toolLatencyTotal = 0.0;
        $providerLatencyTotal = $providerLatency;
        $previousSignature = '';
        $duplicateRounds = 0;
        $forcedSynthesis = false;
        $finalAnswerResult = null;

        while (isset($response['choices'][0]['message']['tool_calls']) && $round < $maxToolRounds) {
            $round++;
            $assistantMessage = $response['choices'][0]['message'];

            // Duplicate-call detection: if the model repeats the exact same
            // tool call(s) in consecutive rounds it is looping. Stop executing
            // and fall through to a forced synthesis pass instead of burning
            // the whole round budget on identical, unproductive calls.
            $signature = $this->toolCallSignature($assistantMessage['tool_calls'] ?? []);
            if ($signature !== '' && $signature === $previousSignature) {
                $duplicateRounds++;
            } else {
                $duplicateRounds = 0;
            }
            $previousSignature = $signature;

            if ($duplicateRounds >= 1) {
                $forcedSynthesis = true;

                break;
            }

            $enhancedMessages[] = $assistantMessage;

            foreach ($assistantMessage['tool_calls'] as $toolCall) {
                $function = $toolCall['function'] ?? [];
                $name = (string) ($function['name'] ?? '');
                $rawArguments = $function['arguments'] ?? [];
                $args = [];
                $validArguments = true;

                if (is_string($rawArguments)) {
                    $decoded = json_decode($rawArguments, true);
                    if (! is_array($decoded)) {
                        $validArguments = false;
                    } else {
                        $args = $decoded;
                    }
                } elseif (is_array($rawArguments)) {
                    $args = $rawArguments;
                } else {
                    $validArguments = false;
                }

                $toolStart = microtime(true);
                $validationOutcome = 'success';
                $result = null;

                if (! $validArguments) {
                    $validationFailures++;
                    $validationOutcome = 'invalid_arguments';
                    $result = ['error' => 'Tool arguments must be a valid JSON object.'];
                } else {
                    try {
                        // Force the LLM to use the turn's resolved collection so it
                        // cannot search an arbitrary corpus (e.g. org-docs) when the
                        // user selected a specific topic/collection.
                        if ($name === 'retrieve_context' && $this->resolvedContextCollection !== null
                            && (! isset($args['collection']) || $args['collection'] !== $this->resolvedContextCollection)) {
                            $args['collection'] = $this->resolvedContextCollection;
                            Log::debug('chat.retrieve_context_collection_forced', [
                                'tool' => $name,
                                'original_collection' => $args['collection'] ?? null,
                                'forced_collection' => $this->resolvedContextCollection,
                            ]);
                        }

                        if ($name === 'missing_tool') {
                            // Intercept missing_tool: do NOT execute via registry.
                            // Log to tool_suggestions and break the loop with a
                            // user-facing message.
                            try {
                                \App\Models\ToolSuggestion::create([
                                    'conversation_id' => $conversationId ?? null,
                                    'user_query' => $args['user_query'] ?? '',
                                    'suggested_tool' => $args['suggested_tool'] ?? '',
                                    'reason' => $args['reason'] ?? '',
                                    'status' => 'pending',
                                ]);
                            } catch (\Throwable $e) {
                                Log::warning('tool_suggestion_log_failed', ['error' => $e->getMessage()]);
                            }
                            $result = ['message' => 'I don\'t have a tool for that yet, but I\'ve recorded the suggestion.'];
                            $finalAnswerResult = $result;
                            break 2;
                        }

                        $result = $this->toolRegistry->call($name, $args, $authContext);

                        // Capture the terminal final_answer tool result so it can be
                        // used directly as the final answer (sources, links included).
                        if ($name === 'final_answer') {
                            $finalAnswerResult = $result;
                        }
                    } catch (ToolAuthorizationException $e) {
                        $terminalError = [
                            'status' => 403,
                            'error' => 'tool_unauthorized',
                            'message' => $e->getMessage(),
                        ];
                        $lastValidationOutcome = 'unauthorized';

                        break 2;
                    } catch (UnknownToolException $e) {
                        $validationFailures++;
                        $validationOutcome = 'unknown_tool';
                        $result = ['error' => 'Unknown tool: '.$name];
                    } catch (ToolValidationException $e) {
                        $validationFailures++;
                        $validationOutcome = 'invalid_arguments';
                        $result = ['error' => $e->getMessage()];
                    } catch (\Throwable $e) {
                        Log::error('Tool execution failed', [
                            'tool' => $name,
                            'error_type' => get_class($e),
                            'error_message' => $e->getMessage(),
                            'trace' => $e->getTraceAsString(),
                        ]);

                        $terminalError = [
                            'status' => 500,
                            'error' => 'tool_execution_failed',
                            'message' => 'Tool execution failed.',
                        ];
                        $lastValidationOutcome = 'domain_error';

                        break 2;
                    }
                }

                $toolLatency = microtime(true) - $toolStart;
                $toolLatencyTotal += $toolLatency;
                $lastToolName = $name;
                $lastValidationOutcome = $validationOutcome;

                $classification = $this->toolRegistry->classifications()[$name] ?? 'unknown';

                $this->observability->emit('chat.tool.execution', [
                    'trace_id' => $traceId,
                    'span_id' => $spanId,
                    'tool' => $name,
                    'classification' => $classification,
                    'latency_ms' => (int) ($toolLatency * 1000),
                    'validation_outcome' => $validationOutcome,
                    'round' => $round,
                ]);

                $sanitizedResult = $this->sanitizer->sanitize($result, $intentName, $topicSlug);

                $executedToolCalls[] = [
                    'id' => $toolCall['id'] ?? '',
                    'type' => $toolCall['type'] ?? 'function',
                    'function' => [
                        'name' => $name,
                        'arguments' => is_string($function['arguments'] ?? '') ? $function['arguments'] : json_encode($args, JSON_UNESCAPED_UNICODE),
                    ],
                    'result' => $sanitizedResult,
                ];

                $enhancedMessages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $toolCall['id'] ?? '',
                    'content' => json_encode($sanitizedResult, JSON_UNESCAPED_UNICODE),
                ];

                if (in_array($validationOutcome, ['invalid_arguments', 'unknown_tool'], true)
                    && $validationFailures > $maxValidationAttempts) {
                    $terminalError = [
                        'status' => 422,
                        'error' => 'validation_failed',
                        'message' => 'Tool call validation failed after the configured number of attempts.',
                    ];

                    break 2;
                }
            }

            if ($terminalError !== null) {
                break;
            }

            // Follow-up rounds must not force another tool call, otherwise the
            // model can never produce the final answer.
            try {
                $start = microtime(true);
                $response = $this->llmProvider->completeWithTools($enhancedMessages, $tools, $model, $temperature, $maxTokens, 'auto');
                $providerLatency = microtime(true) - $start;
                $providerLatencyTotal += $providerLatency;

                $this->observability->emit('chat.provider.response', [
                    'trace_id' => $traceId,
                    'span_id' => $spanId,
                    'model' => $model,
                    'provider' => 'mimo',
                    'latency_ms' => (int) ($providerLatency * 1000),
                    'prompt_tokens' => $response['usage']['prompt_tokens'] ?? null,
                    'completion_tokens' => $response['usage']['completion_tokens'] ?? null,
                    'total_tokens' => $response['usage']['total_tokens'] ?? null,
                    'has_tool_calls' => isset($response['choices'][0]['message']['tool_calls']),
                    'round' => $round + 1,
                ]);
            } catch (\Throwable $e) {
                $this->observability->emit('chat.turn.end', [
                    'trace_id' => $traceId,
                    'span_id' => $spanId,
                    'status' => 'provider_error',
                    'tool_rounds' => $round,
                    'model' => $model,
                    'validation_outcome' => $lastValidationOutcome,
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => 'LLM tool loop failed: '.$e->getMessage(),
                    'error_type' => get_class($e),
                ], 500);
            }
        }

        if ($terminalError !== null) {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => $terminalError['error'],
                'tool_rounds' => $round,
                'model' => $model,
                'validation_outcome' => $lastValidationOutcome,
            ]);

            return response()->json([
                'status' => 'error',
                'error' => $terminalError['error'],
                'message' => $terminalError['message'],
            ], $terminalError['status']);
        }

        if (isset($response['choices'][0]['message']['tool_calls'])) {
            // The model kept requesting tools without ever producing a final
            // answer (round limit reached, or it looped on the same call).
            // First, try the ToolChainService pipeline as a structured fallback,
            // then fall back to forceFinalAnswer.
            $toolChainResult = null;
            if ($this->toolChainService !== null && $topicSlug !== null) {
                try {
                    $toolChainResult = $this->toolChainService->run(
                        $enhancedMessages,
                        $model,
                        $temperature,
                        $maxTokens,
                        $topicSlug,
                        $tools
                    );
                    if (! empty($toolChainResult)) {
                        $lastStage = end($toolChainResult);
                        if (isset($lastStage['response']['choices'][0]['message']['content'])) {
                            $response = $lastStage['response'];
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('ToolChainService fallback failed', [
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                    ]);
                }
            }

            // If ToolChainService didn't produce a final answer, force a synthesis
            // pass with tools disabled so the user still gets a useful answer from
            // the context gathered so far, instead of a hard tool_loop_limit error.
            if ($toolChainResult === null || ! isset($response['choices'][0]['message']['content'])) {
                $synthesized = $this->forceFinalAnswer($enhancedMessages, $model, $temperature, $maxTokens);

                // forceFinalAnswer returns raw, unsanitized content. Sanitize before
                // the emptiness check so reasoning-only synthesis is treated as
                // empty and falls back to the tool-result summary when tools ran.
                $sanitizedSynthesized = $this->sanitizeAssistantContent($synthesized);

                if ($sanitizedSynthesized !== '') {
                    $forcedSynthesis = true;
                    $response = [
                        'choices' => [[
                            'message' => ['content' => $sanitizedSynthesized],
                            'finish_reason' => 'stop',
                        ]],
                    ];
                } elseif (! empty($executedToolCalls)) {
                    // Forced synthesis returned no usable content (e.g. reasoning
                    // only) but tools did execute. Fall back to a server-defined
                    // summary of executed tool results instead of a hard error so
                    // the user still receives an answer.
                    $forcedSynthesis = true;
                    $response = [
                        'choices' => [[
                            'message' => ['content' => $this->buildForcedToolSummary($executedToolCalls)],
                            'finish_reason' => 'stop',
                        ]],
                    ];
} else {
                    $this->observability->emit('chat.turn.end', [
                        'trace_id' => $traceId,
                        'span_id' => $spanId,
                        'status' => 'tool_loop_limit',
                        'tool_rounds' => $round,
                        'model' => $model,
                        'validation_outcome' => $lastValidationOutcome,
                    ]);

                    return response()->json([
                        'status' => 'error',
                        'error' => 'tool_loop_limit',
                        'message' => 'Tool execution exceeded the configured maximum number of rounds.',
                    ], 502);
                }
            }
        }
        $userLang = $this->detectUserLanguage($messages);
        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''), $intentName, $userLang);
        $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);

        // If the terminal final_answer tool was executed, use its structured
        // result directly as the final answer (sources and links included),
        // overriding the model content so formatResponse emits the tool text.
        if ($finalAnswerResult !== null && is_array($finalAnswerResult)) {
            $finalAnswerText = (string) ($finalAnswerResult['final_answer'] ?? '');
            $answerSources = $finalAnswerResult['sources'] ?? $this->grounding;
            $answerLinks = $finalAnswerResult['links'] ?? [];
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($finalAnswerText, $intentName, $topicSlug);
        }

        // Guarantee candidate-profile deep-links are present even when the model
        // wrote the final answer itself (tool-calling path).
        $sanitizedAnswer = $this->appendCandidateResults($sanitizedAnswer, $executedToolCalls, $intentName, $topicSlug);

        // Recovery: the model produced reasoning-only content (no usable answer)
        // but tools already ran. Try one clean synthesis, then fall back to a
        // deterministic tool-result summary instead of a hard 502.
        if ($sanitizedAnswer === '' && ! empty($executedToolCalls)) {
            $synthesized = $this->forceFinalAnswer($enhancedMessages, $model, $temperature, $maxTokens);
            $sanitizedSynthesized = $this->sanitizeAssistantContent($synthesized, $intentName, $userLang);
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($sanitizedSynthesized, $intentName, $topicSlug);

            if ($sanitizedAnswer === '') {
                $sanitizedAnswer = $this->buildForcedToolSummary($executedToolCalls);
            }
        }

        // Last-resort recovery: append candidate deep-links if a candidates tool
        // ran, else run the domain tool server-side so candidate_search still
        // returns results + links instead of an empty_response.
        if ($sanitizedAnswer === '') {
            $sanitizedAnswer = $this->recoverEmptyAnswer($intentName, $messages, $topicSlug, $userId, $conversation, $executedToolCalls);
        }

        if ($sanitizedAnswer === '') {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'empty_response',
                'tool_rounds' => $round,
                'model' => $model,
                'validation_outcome' => $lastValidationOutcome,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'trace' => $this->getTrace(),
            ], 502);
        }

        $executedNames = array_values(array_unique(array_map(
            static fn (array $call): string => (string) ($call['function']['name'] ?? ''),
            $executedToolCalls
        )));

        $this->persistAssistant($messages, $stored, $conversation, (string) $sanitizedAnswer, $finalAnswerResult, [
            'intent' => $intentName,
            'channel' => 'completions',
            'content_format' => 'markdown',
            'tool_rounds' => $round,
            'validation_outcome' => $lastValidationOutcome,
        ]);

        $this->history->saveContext((int) $conversation->id, [
            'last_intent' => $intentName,
            'last_tool' => $lastToolName,
            'last_validation_outcome' => $lastValidationOutcome,
            'tool_rounds' => $round,
            'tools' => $executedNames,
            'updated_at' => now()->toIso8601String(),
        ]);

        $this->observability->emit('chat.turn.end', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'status' => 'success',
            'tool_rounds' => $round,
            'model' => $model,
            'validation_outcome' => $lastValidationOutcome,
            'tool_latency_ms' => (int) ($toolLatencyTotal * 1000),
            'forced_synthesis' => $forcedSynthesis,
        ]);

        $this->dispatchLearningEvent(
            traceId: $traceId,
            spanId: $spanId,
            conversationId: (int) $conversation->id,
            turnIndex: $round,
            toolName: $lastToolName,
            toolClassification: $lastToolName !== null
                ? ($this->toolRegistry->classifications()[$lastToolName] ?? 'unknown')
                : null,
            modelName: $model,
            promptTokens: $response['usage']['prompt_tokens'] ?? null,
            completionTokens: $response['usage']['completion_tokens'] ?? null,
            providerLatencyMs: $providerLatencyTotal * 1000,
            toolLatencyMs: $toolLatencyTotal * 1000,
            validationOutcome: $lastValidationOutcome,
            fallbackReasonCategory: null,
            finalStatus: 'success',
        );

        // Override the response content with the sanitized final answer so
        // formatResponse emits the final_answer tool text rather than stale
        // model content.
        $response['choices'][0]['message']['content'] = $sanitizedAnswer;

        return $this->formatResponse($response, $model, (int) $conversation->id, $executedToolCalls, $traceId, $answerSources ?? $this->grounding, $answerLinks ?? []);
    }

    /**
     * Handle a chat completion request without explicit RAG context
     * (the "1st prompt" shape: plain chat-completions body).
     *
     * When a collection is configured and job data is present, the last user
     * message is used as a grounded query: matching job posts are retrieved
     * and injected into the system prompt so the LLM answers from the
     * knowledge base. This makes the OpenAI-compatible endpoint behave like
     * the legacy RAG endpoint for questions about jobs/candidates.
     *
     * When $tools is provided, the LLM may request tool calls; those are
     * executed via the ToolRegistry and the conversation is re-sent.
     */
    public function complete(array $messages, string $model, float $temperature, ?int $maxTokens, ?string $conversationId = null, ?string $userId = null, ?string $contextCollection = null, ?array $tools = null, ?string $toolChoice = null, ?string $topicSlug = null, ?string $guestUuid = null): JsonResponse
    {
        $traceId = $this->observability->generateTraceId();
        $tools = $this->resolveTools($tools, $userId, $topicSlug);

        if (! empty($tools)) {
            return $this->completeWithTools(
                messages: $messages,
                model: $model,
                temperature: $temperature,
                maxTokens: $maxTokens,
                tools: $tools,
                maxToolRounds: (int) config('chat.tools.max_rounds', 3),
                conversationId: $conversationId,
                userId: $userId,
                toolChoice: $toolChoice,
                contextCollection: $contextCollection,
                topicSlug: $topicSlug,
                guestUuid: $guestUuid,
            );
        }

        $conversation = $this->history->resolveConversation($conversationId, $userId, $guestUuid);
        try {
            $this->enforceTopicPersistence($topicSlug, $conversation);
        } catch (\JsonException $e) {
            return response()->json([
                'status' => 'error',
                'error' => 'topic_switch_forbidden',
                'message' => $e->getMessage(),
            ], 400);
        }
        $stored = $this->history->recentMessages((int) $conversation->id);
        $messages = $this->history->merge($messages, $stored);

        // Resolve effective topic once: explicit topic_slug, then stored
        // initial_topic, then first-enabled-topic fallback.
        $effectiveTopic = $this->resolveEffectiveTopic($topicSlug, $conversation);

        // Persist the initial topic when a conversation starts with a
        // non-default topic, so subsequent turns in the same thread keep
        // using it instead of falling back to the first-enabled topic.
        if ($topicSlug !== null && $topicSlug !== '') {
            $context = $conversation->context ?? [];
            if (! isset($context['initial_topic'])) {
                $this->history->saveContext((int) $conversation->id, ['initial_topic' => $topicSlug]);
            }
        }

        $spanId = $this->observability->generateSpanId();

        $this->observability->emit('chat.turn.start', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'conversation_id' => (int) $conversation->id,
            'user_id' => $userId,
            'model' => $model,
            'tool_count' => 0,
        ]);

        $finalAnswerResult = null;

        // Parse intent for metrics/routing (does not alter flow for chat-only queries).
        $intent = $this->llmClassifier->classify($messages);
        $intentName = $intent['intent'] ?? 'chat';
        $messages = $this->injectSystemPrompt($messages, $intentName, $intent, $effectiveTopic, $conversation);

        $jobPostResponse = $this->tryDeterministicJobPostResponse($intent, $messages, $effectiveTopic);
        if ($jobPostResponse !== null) {
            $answer = $jobPostResponse['answer'];
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
            $this->persistAssistant($messages, $stored, $conversation, $sanitizedAnswer, $finalAnswerResult, array_merge([
                'intent' => $intentName,
                'channel' => 'completions',
                'content_format' => 'markdown',
            ], $jobPostResponse['meta'] ?? []));
            $this->grounding = ['collection' => $intent['collection'] ?? 'jobvision-chat', 'chunks' => 0];

            return $this->formatResponse([
                'choices' => [[
                    'message' => ['content' => $sanitizedAnswer],
                    'finish_reason' => 'stop',
                ]],
            ], $model, (int) $conversation->id);
        }

        $contextCollection = $contextCollection ?? $this->topicRegistry->resolveCollection($effectiveTopic, [], null);
        $this->resolvedContextCollection = $contextCollection;

        $enhancedMessages = $this->groundWithContext($messages, $contextCollection, $intentName, $effectiveTopic);

        try {
            $start = microtime(true);
            $response = $this->llmProvider->complete($enhancedMessages, $model, $temperature, $maxTokens);
            $latency = microtime(true) - $start;

            $this->observability->emit('chat.provider.response', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'model' => $model,
                'provider' => 'mimo',
                'latency_ms' => (int) ($latency * 1000),
                'prompt_tokens' => $response['usage']['prompt_tokens'] ?? null,
                'completion_tokens' => $response['usage']['completion_tokens'] ?? null,
                'total_tokens' => $response['usage']['total_tokens'] ?? null,
                'has_tool_calls' => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Chat LLM completion failed', ['error' => $e->getMessage(), 'model' => $model, 'intent' => $intentName]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to process chat completion: '.$e->getMessage(),
                'error_type' => get_class($e),
            ], 500);
        }

        $userLang = $this->detectUserLanguage($messages);
        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''), $intentName, $userLang);
        $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
        if ($sanitizedAnswer === '') {
            // Reasoning-only content with no tools: try one clean synthesis
            // before giving up with a 502.
            $synthesized = $this->forceFinalAnswer($messages, $model, $temperature, $maxTokens);
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay(
                $this->sanitizeAssistantContent($synthesized, $intentName, $userLang),
                $intentName,
                $topicSlug
            );
        }
        if ($sanitizedAnswer === '') {
            $sanitizedAnswer = $this->recoverEmptyAnswer($intentName, $messages, $topicSlug, $userId, $conversation, []);
        }
        if ($sanitizedAnswer === '') {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'empty_response',
                'tool_rounds' => 0,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'trace' => $this->getTrace(),
            ], 502);
        }
        $this->persistAssistant($messages, $stored, $conversation, (string) $sanitizedAnswer, $finalAnswerResult, [
            'intent' => $intentName,
            'channel' => 'completions',
        ]);

        $this->observability->emit('chat.turn.end', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'status' => 'success',
            'tool_rounds' => 0,
            'model' => $model,
        ]);

        return $this->formatResponse($response, $model, (int) $conversation->id, [], $traceId);
    }

    /**
     * Handle a RAG-grounded chat query (the "2nd prompt" shape: collection_id + top_k).
     */
    public function completeWithCollection(array $messages, string $model, string $collectionName, int $topK, float $temperature = 0.3, ?int $maxTokens = null, ?string $conversationId = null, ?string $userId = null, ?string $guestUuid = null): JsonResponse
    {
        $traceId = $this->observability->generateTraceId();
        $intent = $this->llmClassifier->classify($messages);
        $intentName = $intent['intent'] ?? 'chat';
        $topicSlug = null;

        $conversation = $this->history->resolveConversation($conversationId, $userId, $guestUuid);
        try {
            $this->enforceTopicPersistence($topicSlug, $conversation);
        } catch (\JsonException $e) {
            return response()->json([
                'status' => 'error',
                'error' => 'topic_switch_forbidden',
                'message' => $e->getMessage(),
            ], 400);
        }
        $stored = $this->history->recentMessages((int) $conversation->id);
        $messages = $this->history->merge($messages, $stored);
        $messages = $this->injectSystemPrompt($messages, $intentName, $intent, $topicSlug, $conversation);

        $spanId = $this->observability->generateSpanId();

        $this->observability->emit('chat.turn.start', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'conversation_id' => (int) $conversation->id,
            'user_id' => $userId,
            'model' => $model,
            'tool_count' => 0,
            'collection' => $collectionName,
        ]);

        $jobPostResponse = $this->tryDeterministicJobPostResponse($intent, $messages);
        if ($jobPostResponse !== null) {
            $answer = $jobPostResponse['answer'];
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
            $this->persistAssistant($messages, $stored, $conversation, $sanitizedAnswer, null, array_merge([
                'intent' => $intentName,
                'channel' => 'query',
                'collection_id' => $collectionName,
                'content_format' => 'markdown',
            ], $jobPostResponse['meta'] ?? []));
            $this->grounding = ['collection' => $collectionName, 'chunks' => 0];

            return $this->formatResponse([
                'choices' => [[
                    'message' => ['content' => $sanitizedAnswer],
                    'finish_reason' => 'stop',
                ]],
            ], $model, (int) $conversation->id);
        }

        $lastUserMessage = $this->getLastUserMessage($messages);

        if (! $lastUserMessage) {
            $this->grounding = ['collection' => $collectionName, 'chunks' => 0];

            try {
                $start = microtime(true);
                $response = $this->llmProvider->complete($messages, $model, $temperature, $maxTokens);
                $latency = microtime(true) - $start;

                $this->observability->emit('chat.provider.response', [
                    'trace_id' => $traceId,
                    'span_id' => $spanId,
                    'model' => $model,
                    'provider' => 'mimo',
                    'latency_ms' => (int) ($latency * 1000),
                    'prompt_tokens' => $response['usage']['prompt_tokens'] ?? null,
                    'completion_tokens' => $response['usage']['completion_tokens'] ?? null,
                    'total_tokens' => $response['usage']['total_tokens'] ?? null,
                    'has_tool_calls' => false,
                ]);
            } catch (\Throwable $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to process chat query: '.$e->getMessage(),
                    'error_type' => get_class($e),
                ], 500);
            }

            $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
            if ($sanitizedAnswer === '') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
                    'trace_id' => $traceId,
                    'span_id' => $spanId,
                ], 502);
            }
            $this->persistAssistant($messages, $stored, $conversation, (string) $sanitizedAnswer, null, [
                'intent' => $intentName,
                'channel' => 'query',
            ]);

            return $this->formatResponse($response, $model, (int) $conversation->id, [], $traceId);
        }

        $query = $lastUserMessage['content'] ?? '';

        // Two-step retrieval: fetch chunks, then validate confidence
        $chunks = $this->promptBuilder->retrieveContext($collectionName, $query, $topK);
        $hasValidContext = $this->promptBuilder->validateContextConfidence($chunks);
        $ragContext = '';

        $this->grounding = ['collection' => $collectionName, 'chunks' => count($chunks)];

        if ($hasValidContext) {
            $ragContext = $this->promptBuilder->formatContext($chunks, $intentName);
        }

        // Inject context into messages
        $enhancedMessages = $this->promptBuilder->injectContext($messages, $ragContext);

        // Call LLM provider
        try {
            $start = microtime(true);
            $response = $this->llmProvider->complete($enhancedMessages, $model, $temperature, $maxTokens);
            $latency = microtime(true) - $start;

            $this->observability->emit('chat.provider.response', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'model' => $model,
                'provider' => 'mimo',
                'latency_ms' => (int) ($latency * 1000),
                'prompt_tokens' => $response['usage']['prompt_tokens'] ?? null,
                'completion_tokens' => $response['usage']['completion_tokens'] ?? null,
                'total_tokens' => $response['usage']['total_tokens'] ?? null,
                'has_tool_calls' => false,
                'chunks' => count($chunks),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to process chat query: '.$e->getMessage(),
                'error_type' => get_class($e),
            ], 500);
        }

        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
        $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
        if ($sanitizedAnswer === '') {
            $sanitizedAnswer = $this->recoverEmptyAnswer($intentName, $messages, $topicSlug, $userId, $conversation, []);
        }
        if ($sanitizedAnswer === '') {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'empty_response',
                'tool_rounds' => 0,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'trace' => $this->getTrace(),
            ], 502);
        }
        $this->persistAssistant($messages, $stored, $conversation, (string) $sanitizedAnswer, null, [
            'intent' => $intentName,
            'channel' => 'query',
            'collection_id' => $collectionName,
            'retrieved_chunks' => count($chunks),
        ]);

        $this->observability->emit('chat.turn.end', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'status' => 'success',
            'tool_rounds' => 0,
            'model' => $model,
            'collection' => $collectionName,
            'chunks' => count($chunks),
        ]);

        return $this->formatResponse($response, $model, (int) $conversation->id);
    }

    /**
     * Assemble and inject the server-owned system prompt into the messages,
     * replacing any client-supplied system message. The assembled prompt
     * combines the active base persona and the topic template for the
     * classified intent; RAG context is appended later by groundWithContext()
     * via PromptBuilder::injectContext().
     *
     * @param  array<int,array<string,mixed>>  $messages
     * @param  array{intent:string,collection:?string,query:?string,confidence:float,reasoning:string,suggested_tools:array,extracted_params:array}  $classification
     */
    protected function injectSystemPrompt(array $messages, string $intent, array $classification, ?string $topicSlug = null, ?ChatConversation $conversation = null): array
    {
        // Full tool definitions (not just names) so the model knows each tool's
        // schema and can select the correct tool for the turn.
        $toolDefinitions = $this->toolRegistry->definitions();
        $availableTools = json_encode($toolDefinitions, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $responseStructure = [
            'tool' => config('chat.response_structure.tool_name', 'final_answer'),
            'required' => config('chat.response_structure.required_fields', ['final_answer']),
            'optional' => config('chat.response_structure.optional_fields', ['sources', 'links']),
            'instruction' => config('chat.generative_ui.enabled', false)
                ? 'You MUST call the final_answer tool at the end of every tool-calling turn. Provide final_answer in markdown. Optionally include summary (short answer), sections ({title, body} detail sections), sources and links. Links: {url, internal?, label?}. Internal links are rendered by the generative UI; external links show a warning and open in a new tab.'
                : 'You MUST call the final_answer tool at the end of every tool-calling turn. Provide final_answer in markdown. Optionally include summary (short answer), sections ({title, body} detail sections), sources and links. Links: {url, internal?, label?}. Internal links are plain text references; external links open in a new tab.',
        ];

        // Resolve the effective topic: explicit topic_slug wins, then the
        // conversation's stored initial_topic, then the first enabled topic.
        // This keeps greetings/no-tool turns in a health/safety conversation
        // from defaulting to the recruitment persona.
        $effectiveTopic = $this->resolveEffectiveTopic($topicSlug, $conversation);

        // Suppress the intent-specific topic fragment when the detected intent
        // does not belong to the user-selected topic. This stops job/candidate
        // instructions from leaking into an unrelated topic (e.g. a
        // company-profile turn the classifier mislabels as a job intent).
        $includeTopicPrompt = $this->intentBelongsToTopic($intent, $classification['collection'] ?? null, $effectiveTopic);

        $systemPrompt = $this->promptBuilder->buildSystemPrompt($intent, [
            'current_date' => now()->toDateString(),
            'user_language' => $this->promptBuilder->detectUserLanguage($messages),
            'conversation_summary' => $classification['reasoning'] ?? '',
            'available_tools' => $availableTools,
            'response_structure' => json_encode($responseStructure, JSON_UNESCAPED_UNICODE),
        ], $includeTopicPrompt);

        if ($systemPrompt === '') {
            return array_values(array_filter($messages, fn ($m) => (($m['role'] ?? '') !== 'system')));
        }

        // First-turn instruction: the very first message after selecting a topic
        // must tell the model its goal is to understand the issue and pick the
        // next tool. Detect first turn: no prior assistant message exists.
        $hasPriorAssistant = false;
        foreach ($messages as $m) {
            if (($m['role'] ?? '') === 'assistant') {
                $hasPriorAssistant = true;
                break;
            }
        }
        if (! $hasPriorAssistant) {
            $systemPrompt .= "\n\n---\n\n# هدف پیام اول (First Message Goal)\nهدف پیام اول این است که دقیقاً بفهمیم مساله کاربر در مورد موضوع چگونه است و ابزاری که باید به ترتیب بعداً استفاده شود تعیین کنیم. هرچه قبل از صدا زدن ابزار بیشتری در مورد مساله بدانیم، بهتر است. ابزار بعدی را با توجه به نتیجه ابزار قبلی انتخاب کن.";
        }

        $filtered = array_values(array_filter($messages, fn ($m) => (($m['role'] ?? '') !== 'system')));
        array_unshift($filtered, ['role' => 'system', 'content' => $systemPrompt]);

        return $filtered;
    }

    /**
     * Decide whether the intent-specific topic prompt fragment should be
     * included for the current turn.
     *
     * Returns false only when a topic was explicitly selected, the intent is
     * not the generic `chat` intent, and the intent's resolved collection is
     * outside that topic's collection set. Every other case keeps the legacy
     * behaviour (include the fragment) so unscoped callers are unaffected.
     */
    protected function intentBelongsToTopic(string $intent, ?string $intentCollection, ?string $topicSlug): bool
    {
        if ($topicSlug === null || $topicSlug === '' || $intent === 'chat') {
            return true;
        }

        // Without a resolved collection we cannot prove a mismatch; keep it.
        if ($intentCollection === null || $intentCollection === '') {
            return true;
        }

        $topic = $this->topicRegistry->get($topicSlug);
        $collections = $topic['collections'] ?? [];
        if (! is_array($collections) || $collections === []) {
            // Topic does not declare its collections; do not suppress.
            return true;
        }

        return in_array($intentCollection, $collections, true);
    }

    /**
     * Inject retrieved knowledge into the messages when the corpus has rows
     * and the last user turn is usable as a query.
     *
     * Both the plain chat path and the tool-calling path ground their
     * messages here, so a tool-calling turn sees the same context.
     *
     * @param  array<int,array<string,mixed>>  $messages
     * @param  string|null  $contextCollection  Collection to search.
     * @param  string|null  $intent  Detected intent, forwarded to intent-aware guardrails.
     * @param  string|null  $topicSlug  Selected topic slug (used when resolving the default collection).
     */
    protected function groundWithContext(array $messages, ?string $contextCollection = null, ?string $intent = null, ?string $topicSlug = null): array
    {
        $contextCollection = $contextCollection ?? $this->topicRegistry->resolveCollection($topicSlug ?? $this->topicRegistry->firstEnabledSlug(), [], null);

        $this->grounding = ['collection' => $contextCollection, 'chunks' => 0];

        if (! $this->shouldRetrieveContext($messages, $contextCollection)) {
            return $messages;
        }

        $lastUserMessage = $this->getLastUserMessage($messages);

        if (! $lastUserMessage) {
            return $messages;
        }

        $query = $lastUserMessage['content'] ?? '';
        $topK = (int) config('chat.top_k', 5);

        // Two-step retrieval: fetch chunks, then validate confidence
        $chunks = $this->promptBuilder->retrieveContext($contextCollection, $query, $topK);

        $this->grounding = ['collection' => $contextCollection, 'chunks' => count($chunks)];

        if (! $this->promptBuilder->validateContextConfidence($chunks)) {
            return $messages;
        }

        $ragContext = $this->promptBuilder->formatContext($chunks, $intent);

        if ($ragContext === '') {
            return $messages;
        }

        return $this->promptBuilder->injectContext($messages, $ragContext);
    }

    /**
     * Resolve the tool set for a request.
     *
     * The feature flag is authoritative: when disabled, no tools are exposed
     * and no tool call is executed. Caller-supplied definitions are opt-in
     * and still cannot expand the executable registry allowlist.
     *
     * @param  array<int,array<string,mixed>>|null  $tools
     * @return array<int,array<string,mixed>>
     */
    public function resolveTools(?array $tools, ?string $userId = null, ?string $topicSlug = null, ?ChatConversation $conversation = null): array
    {
        if (! config('chat.tools.enabled', false)) {
            return [];
        }

        if (! empty($tools) && config('chat.tools.allow_client_tools', false)) {
            return $tools;
        }

        $allowedTools = $this->buildAllowedTools($topicSlug, $userId, null, $conversation);

        return $this->toolRegistry->definitions(['user_id' => $userId, 'allowed_tools' => $allowedTools]);
    }

    /**
     * Resolve the effective topic slug for a turn.
     *
     * Precedence:
     *   1. Explicit $topicSlug from the request.
     *   2. The conversation's stored initial_topic (set when the conversation
     *      starts with a topic other than the default).
     *   3. The first enabled topic (legacy fallback).
     *
     * This guarantees that greetings/no-tool turns in a health/safety
     * conversation use the health persona, not the recruitment default.
     */
    protected function resolveEffectiveTopic(?string $topicSlug, ?ChatConversation $conversation = null): string
    {
        if ($topicSlug !== null && $topicSlug !== '') {
            return $topicSlug;
        }

        if ($conversation !== null) {
            $context = $conversation->context ?? [];
            if (isset($context['initial_topic'])
                && is_string($context['initial_topic'])
                && $context['initial_topic'] !== '') {
                return $context['initial_topic'];
            }
        }

        return $this->topicRegistry->firstEnabledSlug();
    }

    /**
     * Enforce topic persistence: if a conversation already has an initial_topic
     * stored, the client must not be able to switch to a different topicSlug.
     *
     * @throws \JsonException
     */
    protected function enforceTopicPersistence(?string $topicSlug, ?ChatConversation $conversation): void
    {
        if ($conversation === null) {
            return;
        }

        $context = $conversation->context ?? [];
        $storedTopic = $context['initial_topic'] ?? null;

        if ($storedTopic !== null && $storedTopic !== '' && $topicSlug !== null && $topicSlug !== '' && $topicSlug !== $storedTopic) {
            throw new \JsonException('Topic switching is not allowed within an existing conversation. Conversation is locked to topic: '.$storedTopic, 400);
        }
    }

    /**
     * Decide whether the request should be grounded with retrieved context.
     *
     * Retrieval is skipped when the conversation carries no user turn, and it
     * is only attempted when the selected collection actually holds rows —
     * otherwise the LLM would be told "no data available" for a greeting.
     */
    protected function shouldRetrieveContext(array $messages, string $collection): bool
    {
        if (! config('chat.rag.auto_context', true)) {
            return false;
        }

        if (! $this->getLastUserMessage($messages)) {
            return false;
        }

        return $this->hasKnowledgeBaseRows($collection);
    }

    /**
     * Check whether the selected collection has any indexed rows.
     *
     * Table-backed collections are checked on their source table so a freshly
     * seeded table is picked up before the vector index is rebuilt; file-backed
     * collections are checked on their indexed chunks.
     */
    protected function hasKnowledgeBaseRows(string $collection): bool
    {
        try {
            $config = config("collections.{$collection}");

            if (is_array($config) && ($config['source_type'] ?? 'table') === 'table') {
                $table = (string) ($config['source_table'] ?? '');

                if ($table !== '' && DB::getSchemaBuilder()->hasTable($table)) {
                    return DB::table($table)->limit(1)->count() > 0;
                }
            }

            if (DB::getSchemaBuilder()->hasTable('document_chunks')) {
                return DB::table('document_chunks')
                    ->where('collection', $collection)
                    ->limit(1)
                    ->count() > 0;
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * Serve a short social/capability turn without exposing tools.
     */
    protected function completeNoToolTurn(
        array $messages,
        array $stored,
        ChatConversation $conversation,
        array $intent,
        string $model,
        float $temperature,
        ?int $maxTokens,
        string $traceId,
        string $spanId,
        ?string $userId,
        ?string $topicSlug = null
    ): JsonResponse {
        try {
            $start = microtime(true);
            $response = $this->llmProvider->complete($messages, $model, $temperature, $maxTokens);
            $latency = microtime(true) - $start;
        } catch (\Throwable $e) {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'provider_error',
                'model' => $model,
                'validation_outcome' => 'not_required',
                'error_type' => get_class($e),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to process chat completion: '.$e->getMessage(),
                'error_type' => get_class($e),
            ], 500);
        }

        $this->observability->emit('chat.provider.response', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'model' => $model,
            'provider' => 'mimo',
            'latency_ms' => (int) ($latency * 1000),
            'prompt_tokens' => $response['usage']['prompt_tokens'] ?? null,
            'completion_tokens' => $response['usage']['completion_tokens'] ?? null,
            'total_tokens' => $response['usage']['total_tokens'] ?? null,
            'has_tool_calls' => false,
            'no_tool' => true,
        ]);

        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
        $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intent['intent'] ?? 'chat', $topicSlug);
        if ($sanitizedAnswer === '') {
            $sanitizedAnswer = $this->recoverEmptyAnswer($intent['intent'] ?? 'chat', $messages, $topicSlug, $userId, $conversation, []);
        }
        if ($sanitizedAnswer === '') {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'empty_response',
                'tool_rounds' => 0,
                'model' => $model,
                'validation_outcome' => 'not_required',
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'trace' => $this->getTrace(),
            ], 502);
        }

        $this->persistAssistant($messages, $stored, $conversation, (string) $sanitizedAnswer, null, [
            'intent' => $intent['intent'] ?? null,
            'channel' => 'completions',
            'content_format' => 'markdown',
            'tool_rounds' => 0,
            'no_tool' => true,
        ]);
        $this->history->saveContext((int) $conversation->id, [
            'last_intent' => $intent['intent'] ?? null,
            'last_tool' => null,
            'last_validation_outcome' => 'not_required',
            'tool_rounds' => 0,
            'tools' => [],
            'updated_at' => now()->toIso8601String(),
        ]);

        $this->observability->emit('chat.turn.end', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'status' => 'success',
            'tool_rounds' => 0,
            'model' => $model,
            'validation_outcome' => 'not_required',
        ]);

        $this->dispatchLearningEvent(
            traceId: $traceId,
            spanId: $spanId,
            conversationId: (int) $conversation->id,
            turnIndex: 0,
            toolName: null,
            toolClassification: null,
            modelName: $model,
            promptTokens: $response['usage']['prompt_tokens'] ?? null,
            completionTokens: $response['usage']['completion_tokens'] ?? null,
            providerLatencyMs: $latency * 1000,
            toolLatencyMs: 0,
            validationOutcome: 'not_required',
            fallbackReasonCategory: null,
            finalStatus: 'success',
        );

        return $this->formatResponse($response, $model, (int) $conversation->id);
    }

    /**
     * Conservative classifier for turns that obviously do not need a tool.
     *
     * Only short, explicit social/capability/metadata questions match. Any
     * domain term, question mark with substantive content, or longer sentence
     * falls through to the tool-capable path.
     *
     * @param  array<int,array<string,mixed>>  $messages
     */
    protected function isObviousNoToolRequest(array $messages): bool
    {
        $lastUserMessage = $this->getLastUserMessage($messages);
        if ($lastUserMessage === null) {
            return true;
        }

        $content = trim((string) ($lastUserMessage['content'] ?? ''));
        if ($content === '') {
            return true;
        }

        if (mb_strlen($content) > 120) {
            return false;
        }

        $patterns = [
            '/\A(?:hi|hello|hey|good\s+(?:morning|afternoon|evening)|how\s+are\s+you|who\s+are\s+you|what\s+can\s+you\s+do|help|thanks|thank\s+you|bye|goodbye|ok|okay|what\s+model\s+are\s+you|which\s+model|what\s+version)\b[\s!.?،:-]*\z/iu',
            '/\A(?:سلام|درود|وقت\s+بخیر|صبح\s+بخیر|شب\s+بخیر|چطوری|چطورید|خوبی|ممنون|متشکرم|مرسی|خداحافظ|شما\s+کی\s+هستید|چه\s+کاری\s+میتوانید(?:\s+انجام\s+دهید)?|کمک|مدل\s+شما\s+چیست|نسخه\s+چند)\b[\s!.?؟،:-]*\z/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $content)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Deterministic job-post intents that have a stored-data responder
     * (`tryDeterministicJobPostResponse`). When that responder does not match,
     * these intents should fall back to a plain completion without tools instead
     * of entering a tool-calling loop that can exhaust the round budget.
     */
    protected function isJobIntent(?string $intent): bool
    {
        return in_array($intent, [
            'job_count',
            'job_latest',
            'job_history',
            'job_changes',
            'job_application_count',
            'job_description',
            'job_title_search',
            'active_jobs',
        ], true);
    }

    /**
     * Format the result from a domain tool call.
     */
    protected function formatDomainToolResult(string $domain, string $intent, ?array $profile, array $result): string
    {
        if ($domain === 'talent' && $intent === 'candidate_search') {
            return $this->formatCandidateSearchResult($profile['profile'] ?? [], $result);
        }

        // Default: return JSON representation
        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    /**
     * Build a deterministic, auditable first-pass report from candidate evidence.
     *
     * @param  array<string,mixed>  $profile
     * @param  array<string,mixed>  $result
     */
    protected function formatCandidateSearchResult(array $profile, array $result): string
    {
        $stats = $result['search_stats'] ?? [];
        $searched = (int) ($stats['searched_profiles'] ?? 0);
        $coverage = $stats['profile_field_coverage'] ?? [];
        $lines = [
            '## آمار دامنه جست‌وجو',
            '- منبع داده: پروفایل‌های ذخیره‌شده‌ی کارجویان؛ جریان کاری: '.($profile['title'] ?? 'candidate search'),
            '- تعداد کل پروفایل‌ها: '.(int) ($stats['total_stored_profiles'] ?? 0),
            '- تعداد بررسی‌شده: '.$searched,
            '- تعداد مستثناشده بر اساس وضعیت: '.(int) ($stats['excluded_profiles'] ?? 0),
            '- تعداد دارای حداقل یک نشانه‌ی واژگانی: '.(int) ($stats['matched_profiles'] ?? $result['matched_count'] ?? 0),
            '- تعداد نمایش‌داده‌شده در این پاسخ: '.count($result['matches'] ?? []),
        ];

        $sourceBreakdown = $stats['source_breakdown'] ?? [];
        $sourceSummary = [];
        foreach ($sourceBreakdown as $source => $count) {
            $sourceLabel = $source === 'jobvision' ? 'JobVision' : $source;
            $sourceSummary[] = $sourceLabel.': '.(int) $count;
        }
        $lines[] = '- توزیع منبع: '.($sourceSummary !== [] ? implode('، ', $sourceSummary) : 'ثبت نشده');

        $coverageLabels = [
            'with_skills' => 'مهارت‌ها',
            'with_education' => 'تحصیلات',
            'with_experience' => 'سوابق شغلی',
            'with_software_skills' => 'مهارت‌های نرم‌افزاری',
            'with_resume_text' => 'متن رزومه',
        ];
        $coverageSummary = [];
        foreach ($coverageLabels as $key => $label) {
            $coverageSummary[] = $label.' '.(int) ($coverage[$key] ?? 0).'/'.$searched;
        }
        $lines[] = '- پوشش فیلدها: '.implode('؛ ', $coverageSummary);
        $lines[] = '- آخرین به‌روزرسانی پروفایل‌ها: '.($stats['last_profile_updated_at'] ?? 'نامشخص');
        $lines[] = '';
        $lines[] = 'این آمار فقط پوشش داده‌های ذخیره‌شده را نشان می‌دهد و صحت یا کامل‌بودن محتوای رزومه‌ها را مستقلاً تأیید نمی‌کند.';
        $lines[] = '';
        $lines[] = $this->formatCandidateMatches($result);

        return implode("\n", $lines);
    }

    /**
     * Build the "نتایج بازیابی اولیه" block: one entry per matched candidate,
     * each with a dashboard deep-link `/hr/candidates?candidate_id=…`.
     *
     * Single source of truth for the candidate-profile link format so both the
     * deterministic domain path and the tool-calling fallback emit identical,
     * clickable links.
     *
     * @param  array<string,mixed>  $result
     */
    protected function formatCandidateMatches(array $result): string
    {
        $lines = ['## نتایج بازیابی اولیه (نه تأیید صلاحیت)'];

        $matches = $result['matches'] ?? [];
        if ($matches === []) {
            $lines[] = 'هیچ نشانه‌ی واژگانی مطابق معیارها در پروفایل‌های بررسی‌شده پیدا نشد؛ این نتیجه به‌تنهایی به معنی نبود کارجوی واجدشرایط نیست.';
        }

        foreach ($matches as $index => $candidate) {
            $lines[] = '';
            $candidateId = (string) ($candidate['id'] ?? '');
            $candidateName = trim((string) ($candidate['name'] ?? '')) ?: 'نام ثبت نشده';
            $candidateName = str_replace(['\\', '[', ']'], ['\\\\', '\\[', '\\]'], $candidateName);
            $candidateLink = $candidateId !== ''
                ? '['.$candidateName.'](/hr/candidates?candidate_id='.rawurlencode($candidateId).')'
                : $candidateName;
            $lines[] = '### نتیجه '.($index + 1).' — '.$candidateLink;
            $lines[] = '- امتیاز بازیابی واژگانی: '.number_format((float) ($candidate['relevance_score'] ?? 0) * 100, 1).'% (امتیاز صلاحیت شغلی نیست)';
            if (isset($candidate['experience_years'])) {
                $lines[] = '- سابقه‌ی کل ثبت‌شده: '.(int) $candidate['experience_years'].' سال؛ این عدد به‌تنهایی سابقه‌ی مرتبط HPHT را ثابت نمی‌کند.';
            }

            $evidenceHits = array_values(array_filter(
                $candidate['requirement_hits'] ?? [],
                fn (array $hit): bool => ! empty($hit['evidence_found'])
            ));
            $missingHits = array_values(array_filter(
                $candidate['requirement_hits'] ?? [],
                fn (array $hit): bool => empty($hit['evidence_found'])
            ));
            $sectionLabels = [
                'skills' => 'مهارت‌ها',
                'software_skills' => 'مهارت‌های نرم‌افزاری',
                'education' => 'تحصیلات',
                'experience' => 'سوابق شغلی',
            ];

            if ($evidenceHits !== []) {
                $lines[] = '- معیارهای دارای نشانه‌ی متنی:';
                foreach ($evidenceHits as $hit) {
                    $sections = array_map(
                        fn (string $section): string => $sectionLabels[$section] ?? $section,
                        $hit['matched_sections'] ?? []
                    );
                    $lines[] = '  - '.($hit['skill'] ?? 'معیار نامشخص').': '.implode('، ', $hit['matched_terms'] ?? [])
                        .($sections !== [] ? ' (بخش: '.implode('، ', $sections).')' : '');
                }
            }

            if ($missingHits !== []) {
                $lines[] = '- برای این معیارها تطبیق واژگانی پیدا نشد (به معنی رد کارجو نیست): '.implode('؛ ', array_column($missingHits, 'skill'));
            }

            foreach (['education' => 'تحصیلات ثبت‌شده', 'experience' => 'سوابق شغلی ثبت‌شده'] as $key => $label) {
                $items = array_slice($candidate[$key] ?? [], 0, 3);
                if ($items !== []) {
                    $lines[] = '- '.$label.': '.implode(' | ', $items);
                }
            }
        }

        if (! empty($result['note'])) {
            $lines[] = '';
            $lines[] = $result['note'];
        }

        return implode("\n", $lines);
    }

    /**
     * Guarantee the candidate-profile deep-links are present in a tool-calling
     * answer. In the tool-calling path the model writes `final_answer` itself
     * and does not know the `/hr/candidates?candidate_id=…` URL pattern, so the
     * deterministic matches block is appended server-side when missing.
     *
     * Idempotent: returns $answer unchanged when the intent is not
     * candidate_search, when no candidates tool result exists, or when the
     * answer already contains a candidate deep-link.
     *
     * @param  array<int,array<string,mixed>>  $executedToolCalls
     */
    protected function appendCandidateResults(string $answer, array $executedToolCalls, string $intent, ?string $topicSlug): string
    {
        if ($intent !== 'candidate_search' || str_contains($answer, '/hr/candidates')) {
            return $answer;
        }

        $result = null;
        foreach ($executedToolCalls as $call) {
            if ((string) ($call['function']['name'] ?? '') === 'candidates' && is_array($call['result'] ?? null)) {
                $result = $call['result'];
                break;
            }
        }

        if ($result === null) {
            return $answer;
        }

        $block = $this->formatCandidateMatches($result);
        $block = $this->sanitizer->sanitizeForDisplay($block, $intent, $topicSlug);

        if ($block === '') {
            return $answer;
        }

        return $answer."\n\n".$block;
    }

    /**
     * Last-resort deterministic answer for domain intents (e.g. candidate_search)
     * when the tool-calling loop produced no usable content (reasoning-only
     * response or the model skipped the retrieval tool). Runs the domain
     * provider's suggested tool server-side and formats the result, so the user
     * still gets results + deep-links instead of an empty_response error.
     *
     * Returns null when no domain provider/tool applies or execution fails.
     */
    protected function deterministicDomainAnswer(string $intentName, array $messages, ?string $topicSlug, ?string $userId, $conversation = null): ?string
    {
        $provider = $this->domainRegistry->providerForIntent($intentName);
        if ($provider === null) {
            Log::debug('deterministicDomainAnswer: no provider for intent', ['intent' => $intentName]);

            return null;
        }

        $profile = $provider->resolveProfile($intentName, $messages);
        $toolCall = $profile === null ? null : $provider->suggestToolCall($intentName, $messages, $profile);

        // No predefined job profile matched (arbitrary candidate queries): build
        // a best-effort candidates call from the user message so the user still
        // gets retrieval results + deep-links instead of an empty_response.
        if ($toolCall === null) {
            $toolCall = $this->bestEffortToolCall($provider, $intentName, $messages);
        }

        if ($toolCall === null || ! $this->toolRegistry->isEnabled($toolCall['name'])) {
            Log::warning('deterministicDomainAnswer: no usable tool call', [
                'intent' => $intentName,
                'domain' => $provider->domain(),
                'profile_matched' => $profile !== null,
            ]);

            return null;
        }

        $allowedTools = $this->buildAllowedTools($topicSlug, $userId, null, $conversation);
        if (! in_array($toolCall['name'], $allowedTools, true)) {
            Log::warning('deterministicDomainAnswer: tool not in allowlist', [
                'intent' => $intentName,
                'tool' => $toolCall['name'],
                'allowed' => $allowedTools,
            ]);

            return null;
        }

        try {
            $result = $this->toolRegistry->call(
                $toolCall['name'],
                $toolCall['arguments'],
                ['user_id' => $userId, 'allowed_tools' => $allowedTools]
            );
        } catch (\Throwable $e) {
            Log::warning('deterministicDomainAnswer: tool execution failed', [
                'intent' => $intentName,
                'tool' => $toolCall['name'],
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $answer = $this->formatDomainToolResult($provider->domain(), $intentName, $profile ?? [], $result);

        return $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
    }

    /**
     * Centralized last-resort recovery for an empty final answer. Appends
     * candidate deep-links when a candidates tool already ran, otherwise runs
     * the domain provider's tool server-side (with a best-effort call for
     * candidate_search when no job profile matched). Returns '' only when every
     * strategy fails, so callers can still emit empty_response.
     *
     * @param  array<int,array<string,mixed>>  $executedToolCalls
     */
    protected function recoverEmptyAnswer(string $intent, array $messages, ?string $topicSlug, ?string $userId, $conversation, array $executedToolCalls): string
    {
        $appended = trim($this->appendCandidateResults('', $executedToolCalls, $intent, $topicSlug));
        if ($appended !== '') {
            return $appended;
        }

        return (string) ($this->deterministicDomainAnswer($intent, $messages, $topicSlug, $userId, $conversation) ?? '');
    }

    /**
     * Build a candidates tool call directly from the user message when no
     * predefined job profile matched. Extracts distinctive search terms and
     * feeds them as a single weighted requirement so CandidatesTool can still
     * return evidence-ranked matches with deep-links.
     *
     * @param  array<int,array<string,mixed>>  $messages
     * @return array{name:string,arguments:array<string,mixed>}|null
     */
    protected function bestEffortToolCall($provider, string $intentName, array $messages): ?array
    {
        if ($provider->domain() !== 'talent' || $intentName !== 'candidate_search') {
            return null;
        }

        $lastUser = $this->getLastUserMessage($messages);
        $text = trim((string) ($lastUser['content'] ?? ''));
        if ($text === '') {
            return null;
        }

        $terms = $this->extractSearchTerms($text);
        if ($terms === []) {
            return null;
        }

        return [
            'name' => 'candidates',
            'arguments' => [
                'job_requirements' => [[
                    'skill' => implode(' ', array_slice($terms, 0, 4)),
                    'evidence_terms' => $terms,
                    'weight' => 0.5,
                ]],
                'limit' => 5,
            ],
        ];
    }

    /**
     * Tokenize a free-text query into normalized, de-duplicated search terms,
     * dropping common Persian/English stopwords and very short tokens.
     *
     * @return array<int,string>
     */
    protected function extractSearchTerms(string $text): array
    {
        $stop = [
            'و', 'در', 'به', 'از', 'که', 'این', 'را', 'با', 'برای', 'است', 'می', 'یک',
            'تعدادی', 'لطفا', 'لطفاً', 'جستجو', 'جست‌وجو', 'پیدا', 'کنید', 'کن', 'میخواهم',
            'می‌خواهم', 'نیاز', 'داریم', 'دارم', 'هستیم', 'هست', 'مورد', 'نظر', 'کارجوی',
            'کارجویان', 'فرد', 'افراد', 'شخص', 'دارای', ' آشنا', 'مسلط',
            'the', 'and', 'or', 'with', 'from', 'for', 'find', 'search', 'candidate',
            'candidates', 'please', 'show', 'me', 'who', 'have', 'has', 'role', 'looking',
        ];
        $stop = array_map('trim', $stop);

        $tokens = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $seen = [];
        foreach ($tokens as $token) {
            $term = mb_strtolower(trim($token));
            if ($term === '' || mb_strlen($term) < 2 || in_array($term, $stop, true)) {
                continue;
            }
            $seen[$term] = $term;
        }

        return array_values($seen);
    }

    protected function getLastUserMessage(array $messages): ?array
    {
        $userMessages = array_filter($messages, fn ($m) => ($m['role'] ?? '') === 'user');
        if (empty($userMessages)) {
            return null;
        }

        return end($userMessages);
    }

    /**
     * Detect the language of the last user message so the reasoning guard can
     * gate its English-as-CoT heuristic on the user's actual language. Returns
     * null when there is no user text (guard falls back to marker-only).
     */
    protected function detectUserLanguage(array $messages): ?string
    {
        $lastUser = $this->getLastUserMessage($messages);
        $text = trim((string) ($lastUser['content'] ?? ''));

        if ($text === '') {
            return null;
        }

        return app(LanguageDetector::class)->detect($text);
    }

    /**
     * Handle a chat completion request with native tool-calling support,
     * streaming SSE events to the client as tools execute.
     *
     * Yields events:
     *   - tool_execution_start: {tool, args, id}
     *   - tool_execution_end:   {tool, result, id}
     *   - assistant_message:    {content, sources, tool_calls}
     *
     * Each event is emitted as server-sent events so the frontend can render
     * real-time tool progress bubbles alongside the final answer or
     * display an error if the LLM request fails.
     */
    public function completeWithToolsStreaming(array $messages, string $model, float $temperature, ?int $maxTokens, array $tools, int $maxToolRounds = 3, ?string $conversationId = null, ?string $userId = null, ?string $toolChoice = null, ?string $contextCollection = null, ?string $topicSlug = null, ?string $guestUuid = null): \Generator
    {
        $traceId = $this->observability->generateTraceId();
        try {
            // Initialize debug trace (opt-in via config).
            $this->trace['enabled'] = (bool) config('chat.debug.trace_enabled', false);
            if ($this->trace['enabled']) {
                $lastUser = $this->getLastUserMessage($messages);
                $this->trace['request'] = [
                    'endpoint' => '/api/v2/chat/completions',
                    'model' => $model,
                    'context_collection' => $contextCollection,
                    'message_count' => count($messages),
                    'user_message' => $lastUser['content'] ?? null,
                ];
            }

            $conversation = $this->history->resolveConversation($conversationId, $userId, $guestUuid);
            $this->enforceTopicPersistence($topicSlug, $conversation);
            $stored = $this->history->recentMessages((int) $conversation->id);
            $messages = $this->history->merge($messages, $stored);

            // Resolve effective topic once: explicit topic_slug, then stored
            // initial_topic, then first-enabled-topic fallback.
            $effectiveTopic = $this->resolveEffectiveTopic($topicSlug, $conversation);

            // Persist the initial topic when a conversation starts with a
            // non-default topic, so subsequent turns in the same thread keep
            // using it instead of falling back to the first-enabled topic.
            if ($topicSlug !== null && $topicSlug !== '') {
                $context = $conversation->context ?? [];
                if (! isset($context['initial_topic'])) {
                    $this->history->saveContext((int) $conversation->id, ['initial_topic' => $topicSlug]);
                }
            }

            $spanId = $this->observability->generateSpanId();
            $finalAnswerResult = null;

            $this->observability->emit('chat.turn.start', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'conversation_id' => (int) $conversation->id,
                'user_id' => $userId,
                'model' => $model,
                'tool_count' => count($tools),
                'tool_names' => array_column($tools, 'function.name'),
            ]);

            $classification = $this->llmClassifier->classify($messages);
            $intentName = $classification['intent'] ?? 'chat';
            $messages = $this->injectSystemPrompt($messages, $intentName, $classification, $effectiveTopic, $conversation);

            // Obvious social/capability turns bypass tools entirely, unless the
            // caller explicitly required a tool call.
            if ($toolChoice !== 'required' && $this->isObviousNoToolRequest($messages)) {
                try {
                    $response = $this->llmProvider->complete($messages, $model, $temperature, $maxTokens);
                } catch (\Throwable $e) {
                    yield ['event' => 'error', 'data' => ['message' => 'LLM request failed: '.$e->getMessage(), 'trace_id' => $traceId]];

                    return;
                }

                $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
                $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);

                // If the terminal final_answer tool was executed, use its structured
                // result directly as the final answer (sources and links included),
                // overriding the model content so formatResponse emits the tool text.
                if ($finalAnswerResult !== null && is_array($finalAnswerResult)) {
                    $finalAnswerText = (string) ($finalAnswerResult['final_answer'] ?? '');
                    $answerSources = $finalAnswerResult['sources'] ?? $this->grounding;
                    $answerLinks = $finalAnswerResult['links'] ?? [];
                    $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($finalAnswerText, $intentName, $topicSlug);
                }
                if ($sanitizedAnswer === '') {
                    yield ['event' => 'error', 'data' => ['message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.', 'trace_id' => $traceId]];

                    return;
                }

        $this->persistAssistant($messages, $stored, $conversation, (string) $sanitizedAnswer, $finalAnswerResult, [
            'intent' => $intentName,
            'channel' => 'completions',
            'content_format' => 'markdown',
            'tool_rounds' => $round,
            'validation_outcome' => $lastValidationOutcome,
        ]);
                $this->history->saveContext((int) $conversation->id, [
                    'last_intent' => $intentName,
                    'last_tool' => null,
                    'last_validation_outcome' => 'not_required',
                    'tool_rounds' => 0,
                    'tools' => [],
                    'updated_at' => now()->toIso8601String(),
                ]);

                $this->observability->emit('chat.turn.end', [
                    'trace_id' => $traceId,
                    'span_id' => $spanId,
                    'status' => 'success',
                    'tool_rounds' => 0,
                    'model' => $model,
                    'validation_outcome' => 'not_required',
                ]);

                $this->dispatchLearningEvent(
                    traceId: $traceId,
                    spanId: $spanId,
                    conversationId: (int) $conversation->id,
                    turnIndex: 0,
                    toolName: null,
                    toolClassification: null,
                    modelName: $model,
                    promptTokens: $response['usage']['prompt_tokens'] ?? null,
                    completionTokens: $response['usage']['completion_tokens'] ?? null,
                    providerLatencyMs: 0,
                    toolLatencyMs: 0,
                    validationOutcome: 'not_required',
                    fallbackReasonCategory: null,
                    finalStatus: 'success',
                );

                yield $this->statusEvent('finalizing', 'در حال نوشتن پاسخ...');
                yield ['event' => 'assistant_message', 'data' => $this->assistantMessageData(
                    $sanitizedAnswer,
                    $finalAnswerResult,
                    $this->grounding,
                    []
                )];
                yield ['event' => 'done', 'data' => ['message' => '[DONE]']];

                return;
            }

            $allowedTools = $this->buildAllowedTools($effectiveTopic, $userId, null, $conversation);
            $authContext = ['user_id' => $userId, 'allowed_tools' => $allowedTools];

            // Check if intent is handled by a domain provider
            $provider = $this->domainRegistry->providerForIntent($intentName);
            if ($provider !== null) {
                $profile = $provider->resolveProfile($intentName, $messages);
                $toolCall = $provider->suggestToolCall($intentName, $messages, $profile);

                // Skip deterministic suggestions the topic does not allow so
                // the turn degrades to a normal answer instead of a 403.
                if ($toolCall !== null
                    && $this->toolRegistry->isEnabled($toolCall['name'])
                    && in_array($toolCall['name'], $allowedTools, true)) {
                    yield $this->statusEvent('reviewing', 'در حال بررسی درخواست...');

                    yield ['event' => 'tool_execution_start', 'data' => [
                        'tool' => $toolCall['name'],
                        'tool_label' => $this->toolDisplayLabel($toolCall['name']),
                        'id' => $toolCall['name'].'-'.$conversation->id,
                    ]];

                    try {
                        $result = $this->toolRegistry->call($toolCall['name'], $toolCall['arguments'], $authContext);
                    } catch (ToolAuthorizationException $e) {
                        yield ['event' => 'error', 'data' => ['message' => $e->getMessage(), 'trace_id' => $traceId]];

                        return;
                    } catch (\Throwable $e) {
                        yield ['event' => 'error', 'data' => ['message' => 'Tool execution failed: '.$e->getMessage(), 'trace_id' => $traceId]];

                        return;
                    }

                    yield ['event' => 'tool_execution_end', 'data' => [
                        'tool' => $toolCall['name'],
                        'tool_label' => $this->toolDisplayLabel($toolCall['name']),
                        'result' => $result,
                        'id' => $toolCall['name'].'-'.$conversation->id,
                    ]];

                    $answer = $this->formatDomainToolResult($provider->domain(), $intentName, $profile, $result);
                    $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
                    $this->persistAssistant($messages, $stored, $conversation, $sanitizedAnswer, $finalAnswerResult, [
                        'intent' => $intentName,
                        'channel' => 'completions',
                        'matched_profile' => $profile['profile']['title'] ?? null,
                        'content_format' => 'markdown',
                        'tool_rounds' => 0,
                    ]);

                    yield $this->statusEvent('tool_done', 'اجرای ابزار تکمیل شد', [
                        'tool_label' => $this->toolDisplayLabel($toolCall['name']),
                    ]);
                    yield $this->statusEvent('synthesizing', 'در حال آماده‌سازی پاسخ...');
                    yield $this->statusEvent('finalizing', 'پاسخ آماده شد.');
                    yield ['event' => 'assistant_message', 'data' => $this->assistantMessageData(
                        $sanitizedAnswer,
                        $finalAnswerResult,
                        $this->grounding,
                        [[
                            'id' => $toolCall['name'].'-'.$conversation->id,
                            'type' => 'function',
                            'function' => ['name' => $toolCall['name'], 'arguments' => json_encode($toolCall['arguments'], JSON_UNESCAPED_UNICODE)],
                            'result' => $result,
                        ]],
                    )];
                    yield ['event' => 'done', 'data' => ['message' => '[DONE]']];

                    return;
                }
            }

            $contextCollection = $contextCollection ?? $this->topicRegistry->resolveCollection($topicSlug ?? $this->topicRegistry->firstEnabledSlug(), [], null);
            $this->resolvedContextCollection = $contextCollection;

            Log::debug('chat.context_collection_resolved', [
                'collection' => $contextCollection,
                'intent' => $intentName,
            ]);

            $jobPostResponse = $this->tryDeterministicJobPostResponse($classification, $messages, $topicSlug);
            if ($jobPostResponse !== null) {
                $answer = $jobPostResponse['answer'];
                $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
                $this->persistAssistant($messages, $stored, $conversation, $sanitizedAnswer, $finalAnswerResult, array_merge([
                    'intent' => $intentName,
                    'channel' => 'completions',
                    'content_format' => 'markdown',
                ], $jobPostResponse['meta'] ?? []));
                $this->grounding = ['collection' => $classification['collection'] ?? 'jobvision-chat', 'chunks' => 0];
                yield $this->statusEvent('finalizing', 'پاسخ بر اساس داده‌های ذخیره‌شده آماده شد.');
                yield ['event' => 'assistant_message', 'data' => $this->assistantMessageData(
                    $sanitizedAnswer,
                    $finalAnswerResult,
                    $this->grounding,
                    []
                )];
                yield ['event' => 'done', 'data' => ['message' => '[DONE]']];

                return;
            }

            // For deterministic job intents where the stored-data responder did not
            // match, fall back to plain completion without tools to avoid
            // unnecessary tool-calling loops that exhaust the round budget.
            if ($this->isJobIntent($intentName)) {
                yield from $this->completeWithoutToolsTurnStreaming(
                    $messages, $stored, $conversation, $classification, $contextCollection,
                    $model, $temperature, $maxTokens, $traceId, $spanId, $userId
                );

                return;
            }

            if ($intentName === 'candidate_search') {
                $enhancedMessages = $messages;
                yield $this->statusEvent('reviewing', 'در حال بررسی درخواست جست‌وجوی کارجو...');
            } else {
                $enhancedMessages = $this->groundWithContext($messages, $contextCollection, $intentName, $topicSlug);

                if ($this->grounding['chunks'] > 0) {
                    yield $this->statusEvent('retrieving_context', 'در حال جستجو در منابع مرتبط...');
                    yield $this->statusEvent('context_ready', $this->grounding['chunks'].' قطعه یافت شد', [
                        'chunks' => $this->grounding['chunks'],
                        'collection' => $this->grounding['collection'],
                    ]);
                } else {
                    yield $this->statusEvent('context_empty', 'هیچ قسمتی در کلکشن «'.$this->grounding['collection'].'» پیدا نشد', [
                        'collection' => $this->grounding['collection'],
                        'chunks' => 0,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            yield ['event' => 'error', 'data' => ['message' => 'Failed to initialize conversation: '.$e->getMessage(), 'trace_id' => $traceId]];

            return;
        }

        yield $this->statusEvent('reviewing', 'در حال تبدیل درخواست به معیارهای جست‌وجو...');

        try {
            $response = $this->llmProvider->completeWithTools($enhancedMessages, $tools, $model, $temperature, $maxTokens, $toolChoice);
        } catch (\Throwable $e) {
            yield ['event' => 'error', 'data' => ['message' => 'LLM request failed: '.$e->getMessage(), 'trace_id' => $traceId]];

            return;
        }

        // When verbose mode is on, surface model thinking in a dedicated SSE
        // event and record the raw model response + prompt messages in the
        // trace for debug visibility.
        $verbose = (bool) config('chat.debug.verbose', false);
        if ($verbose) {
            $this->trace['raw_model_response'] = $response;
            $this->trace['prompt_messages'] = $enhancedMessages;

            $thinkingContent = $response['choices'][0]['message']['thinking'] ?? $response['thinking'] ?? null;
            if ($thinkingContent !== null && $thinkingContent !== '') {
                yield ['event' => 'thinking', 'data' => [
                    'content' => $thinkingContent,
                    'content_format' => 'markdown',
                ]];
            }
        }

        $round = 0;
        $executedToolCalls = [];
        $validationFailures = 0;
        $maxValidationAttempts = max(0, (int) config('chat.tools.max_validation_attempts', 2));
        $lastToolName = null;
        $lastValidationOutcome = 'not_required';
        $toolLatencyTotal = 0.0;
        $previousSignature = '';
        $duplicateRounds = 0;
        $finalAnswerResult = null;

        while (isset($response['choices'][0]['message']['tool_calls']) && $round < $maxToolRounds) {
            $round++;
            $assistantMessage = $response['choices'][0]['message'];

            // Duplicate-call detection: stop early if the model repeats the
            // same tool call(s) in consecutive rounds instead of burning the
            // whole budget on identical, unproductive calls.
            $signature = $this->toolCallSignature($assistantMessage['tool_calls'] ?? []);
            if ($signature !== '' && $signature === $previousSignature) {
                $duplicateRounds++;
            } else {
                $duplicateRounds = 0;
            }
            $previousSignature = $signature;

            if ($duplicateRounds >= 1) {
                break;
            }

            $enhancedMessages[] = $assistantMessage;

            foreach ($assistantMessage['tool_calls'] as $toolCall) {
                $function = $toolCall['function'] ?? [];
                $name = (string) ($function['name'] ?? '');
                $rawArguments = $function['arguments'] ?? [];
                $args = [];
                $validArguments = true;

                if (is_string($rawArguments)) {
                    $decoded = json_decode($rawArguments, true);
                    if (! is_array($decoded)) {
                        $validArguments = false;
                    } else {
                        $args = $decoded;
                    }
                } elseif (is_array($rawArguments)) {
                    $args = $rawArguments;
                } else {
                    $validArguments = false;
                }

                $toolLabel = $this->toolDisplayLabel($name);
                yield $this->statusEvent('tool_running', 'در حال اجرای '.$toolLabel.'...', [
                    'tool_label' => $toolLabel,
                ]);

                yield ['event' => 'tool_execution_start', 'data' => [
                    'tool' => $name,
                    'tool_label' => $toolLabel,
                    'id' => $toolCall['id'] ?? '',
                ]];

                $toolStart = microtime(true);
                $validationOutcome = 'success';
                $result = null;

                if (! $validArguments) {
                    $validationFailures++;
                    $validationOutcome = 'invalid_arguments';
                    $result = ['error' => 'Tool arguments must be a valid JSON object.'];
                } else {
                    try {
                        // Force the LLM to use the turn's resolved collection so it
                        // cannot search an arbitrary corpus (e.g. org-docs) when the
                        // user selected a specific topic/collection.
                        if ($name === 'retrieve_context' && $this->resolvedContextCollection !== null
                            && (! isset($args['collection']) || $args['collection'] !== $this->resolvedContextCollection)) {
                            $args['collection'] = $this->resolvedContextCollection;
                            Log::debug('chat.retrieve_context_collection_forced', [
                                'tool' => $name,
                                'original_collection' => $args['collection'] ?? null,
                                'forced_collection' => $this->resolvedContextCollection,
                            ]);
                        }

                        // Intercept missing_tool: do NOT execute via registry.
                        // Log to tool_suggestions and break the loop with a
                        // user-facing message.
                        if ($name === 'missing_tool') {
                            try {
                                \App\Models\ToolSuggestion::create([
                                    'conversation_id' => $conversationId ?? null,
                                    'user_query' => $args['user_query'] ?? '',
                                    'suggested_tool' => $args['suggested_tool'] ?? '',
                                    'reason' => $args['reason'] ?? '',
                                    'status' => 'pending',
                                ]);
                            } catch (\Throwable $e) {
                                Log::warning('tool_suggestion_log_failed', ['error' => $e->getMessage()]);
                            }
                            $result = ['message' => 'I don\'t have a tool for that yet, but I\'ve recorded the suggestion.'];
                            $finalAnswerResult = $result;
                            break 2;
                        }

                        $result = $this->toolRegistry->call($name, $args, $authContext);

                        // Capture the terminal final_answer tool result so it can be
                        // used directly as the final answer (sources, links included).
                        if ($name === 'final_answer') {
                            $finalAnswerResult = $result;
                        }
                    } catch (ToolAuthorizationException $e) {
                        $lastValidationOutcome = 'unauthorized';
                        $this->observability->emit('chat.turn.end', [
                            'trace_id' => $traceId,
                            'span_id' => $spanId,
                            'status' => 'tool_unauthorized',
                            'tool_rounds' => $round,
                            'model' => $model,
                            'validation_outcome' => 'unauthorized',
                        ]);

                        yield ['event' => 'error', 'data' => ['error' => 'tool_unauthorized', 'message' => $e->getMessage(), 'trace_id' => $traceId]];

                        return;
                    } catch (UnknownToolException $e) {
                        $validationFailures++;
                        $validationOutcome = 'unknown_tool';
                        $result = ['error' => 'Unknown tool: '.$name];
                    } catch (ToolValidationException $e) {
                        $validationFailures++;
                        $validationOutcome = 'invalid_arguments';
                        $result = ['error' => $e->getMessage()];
                    } catch (\Throwable $e) {
                        Log::error('Tool execution failed', [
                            'tool' => $name,
                            'error_type' => get_class($e),
                            'error_message' => $e->getMessage(),
                            'trace' => $e->getTraceAsString(),
                        ]);

                        $lastValidationOutcome = 'domain_error';
                        $this->observability->emit('chat.turn.end', [
                            'trace_id' => $traceId,
                            'span_id' => $spanId,
                            'status' => 'tool_execution_failed',
                            'tool_rounds' => $round,
                            'model' => $model,
                            'validation_outcome' => 'domain_error',
                        ]);

                        yield ['event' => 'error', 'data' => ['error' => 'tool_execution_failed', 'message' => 'Tool execution failed.', 'trace_id' => $traceId]];

                        return;
                    }
                }

                $toolLatency = microtime(true) - $toolStart;
                $toolLatencyTotal += $toolLatency;
                $lastToolName = $name;
                $lastValidationOutcome = $validationOutcome;

                $sanitizedResult = $this->sanitizer->sanitize($result, $intentName, $topicSlug);
                $classification = $this->toolRegistry->classifications()[$name] ?? 'unknown';

                $this->observability->emit('chat.tool.execution', [
                    'trace_id' => $traceId,
                    'span_id' => $spanId,
                    'tool' => $name,
                    'classification' => $classification,
                    'latency_ms' => (int) ($toolLatency * 1000),
                    'validation_outcome' => $validationOutcome,
                    'round' => $round,
                ]);

                yield ['event' => 'tool_execution_end', 'data' => [
                    'tool' => $name,
                    'tool_label' => $toolLabel,
                    'result' => $sanitizedResult,
                    'id' => $toolCall['id'] ?? '',
                ]];

                // Populate trace for tool calls.
                if ($this->trace['enabled']) {
                    $resultChunks = 0;
                    if (is_array($sanitizedResult) && isset($sanitizedResult['total_chunks'])) {
                        $resultChunks = (int) $sanitizedResult['total_chunks'];
                    } elseif (is_array($sanitizedResult) && isset($sanitizedResult['sources'])) {
                        $resultChunks = count($sanitizedResult['sources']);
                    }

                    $this->trace['tools'][] = [
                        'name' => $name,
                        'arguments' => $args,
                        'result_chunks' => $resultChunks,
                        'latency_ms' => (int) ($toolLatency * 1000),
                        'error' => $validationOutcome !== 'success' ? $validationOutcome : null,
                    ];

                    // If this was retrieve_context, record retrieval info.
                    if ($name === 'retrieve_context' && isset($args['collection'])) {
                        $this->trace['retrieval'] = [
                            'collection' => $args['collection'],
                            'chunks_found' => $resultChunks,
                            'chunks_used' => $this->grounding['chunks'] ?? 0,
                        ];
                    }
                }

                yield $this->statusEvent('tool_done', 'مرحله اجرای '.$toolLabel.' تکمیل شد', [
                    'tool_label' => $toolLabel,
                ]);

                $executedToolCalls[] = [
                    'id' => $toolCall['id'] ?? '',
                    'type' => $toolCall['type'] ?? 'function',
                    'function' => [
                        'name' => $name,
                        'arguments' => is_string($function['arguments'] ?? '') ? $function['arguments'] : json_encode($args, JSON_UNESCAPED_UNICODE),
                    ],
                    'result' => $sanitizedResult,
                ];

                $enhancedMessages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $toolCall['id'] ?? '',
                    'content' => json_encode($sanitizedResult, JSON_UNESCAPED_UNICODE),
                ];

                if (in_array($validationOutcome, ['invalid_arguments', 'unknown_tool'], true)
                    && $validationFailures > $maxValidationAttempts) {
                    $this->observability->emit('chat.turn.end', [
                        'trace_id' => $traceId,
                        'span_id' => $spanId,
                        'status' => 'validation_failed',
                        'tool_rounds' => $round,
                        'model' => $model,
                        'validation_outcome' => $lastValidationOutcome,
                    ]);

                    yield ['event' => 'error', 'data' => [
                        'error' => 'validation_failed',
                        'message' => 'Tool call validation failed after the configured number of attempts.',
                        'trace_id' => $traceId,
                    ]];

                    return;
                }
            }

            if ($round < $maxToolRounds) {
                yield $this->statusEvent('synthesizing', 'در حال آماده‌سازی پاسخ نهایی...');
            }

            // Follow-up rounds must not force another tool call, otherwise the
            // model can never produce the final answer.
            try {
                $response = $this->llmProvider->completeWithTools($enhancedMessages, $tools, $model, $temperature, $maxTokens, 'auto');
            } catch (\Throwable $e) {
                $this->observability->emit('chat.turn.end', [
                    'trace_id' => $traceId,
                    'span_id' => $spanId,
                    'status' => 'provider_error',
                    'tool_rounds' => $round,
                    'model' => $model,
                    'validation_outcome' => $lastValidationOutcome,
                ]);

                yield ['event' => 'error', 'data' => ['message' => 'LLM tool loop failed: '.$e->getMessage(), 'trace_id' => $traceId]];

                return;
            }
        }

        if (isset($response['choices'][0]['message']['tool_calls'])) {
            // The model kept requesting tools without producing a final answer
            // (round limit or repeated-call loop). First, try the ToolChainService
            // pipeline as a structured fallback, then fall back to forceFinalAnswer.
            $toolChainResult = null;
            if ($this->toolChainService !== null && $topicSlug !== null) {
                try {
                    $toolChainResult = $this->toolChainService->run(
                        $enhancedMessages,
                        $model,
                        $temperature,
                        $maxTokens,
                        $topicSlug,
                        $tools
                    );
                    if (! empty($toolChainResult)) {
                        $lastStage = end($toolChainResult);
                        if (isset($lastStage['response']['choices'][0]['message']['content'])) {
                            $response = $lastStage['response'];
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('ToolChainService fallback failed', [
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                    ]);
                }
            }

            // If ToolChainService didn't produce a final answer, force a synthesis
            // pass with tools disabled so the user still gets a useful answer from
            // the context gathered so far, instead of a hard tool_loop_limit error.
            if ($toolChainResult === null || ! isset($response['choices'][0]['message']['content'])) {
                $synthesized = $this->forceFinalAnswer($enhancedMessages, $model, $temperature, $maxTokens);

                // forceFinalAnswer returns raw, unsanitized content. Sanitize before
                // the emptiness check so reasoning-only synthesis is treated as
                // empty and falls back to the tool-result summary when tools ran.
                $sanitizedSynthesized = $this->sanitizeAssistantContent($synthesized);

                if ($sanitizedSynthesized !== '') {
                    $response = [
                        'choices' => [[
                            'message' => ['content' => $sanitizedSynthesized],
                            'finish_reason' => 'stop',
                        ]],
                    ];
                } elseif (! empty($executedToolCalls)) {
                    // Forced synthesis returned no usable content (e.g. reasoning
                    // only) but tools did execute. Fall back to a server-defined
                    // summary of executed tool results instead of a hard error so
                    // the user still receives an answer.
                    $response = [
                        'choices' => [[
                            'message' => ['content' => $this->buildForcedToolSummary($executedToolCalls)],
                            'finish_reason' => 'stop',
                        ]],
                    ];
                } else {
                    $this->observability->emit('chat.turn.end', [
                        'trace_id' => $traceId,
                        'span_id' => $spanId,
                        'status' => 'tool_loop_limit',
                        'tool_rounds' => $round,
                        'model' => $model,
                        'validation_outcome' => $lastValidationOutcome,
                    ]);

                    yield ['event' => 'error', 'data' => [
                        'error' => 'tool_loop_limit',
                        'message' => 'Tool execution exceeded the configured maximum number of rounds.',
                        'trace_id' => $traceId,
                    ]];

                    return;
                }
            }
        }

        yield $this->statusEvent('finalizing', 'در حال نوشتن پاسخ...');

        // If the terminal final_answer tool was executed, use its structured
        // result directly as the final answer (sources and links included),
        // instead of relying on the model to re-emit the same text.
        if ($finalAnswerResult !== null && is_array($finalAnswerResult)) {
            $finalAnswerText = (string) ($finalAnswerResult['final_answer'] ?? '');
            $answerSources = $finalAnswerResult['sources'] ?? $this->grounding;
            $answerLinks = $finalAnswerResult['links'] ?? [];
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($finalAnswerText, $intentName, $topicSlug);
        } else {
            $userLang = $this->detectUserLanguage($messages);
            $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''), $intentName, $userLang);
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
            $answerSources = $this->grounding;
            $answerLinks = [];

            // Recovery: reasoning-only content but tools ran. Try one clean
            // synthesis, then a deterministic tool-result summary, before 502.
            if ($sanitizedAnswer === '' && ! empty($executedToolCalls)) {
                $synthesized = $this->forceFinalAnswer($enhancedMessages, $model, $temperature, $maxTokens);
                $sanitizedSynthesized = $this->sanitizeAssistantContent($synthesized, $intentName, $userLang);
                $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($sanitizedSynthesized, $intentName, $topicSlug);

                if ($sanitizedAnswer === '') {
                    $sanitizedAnswer = $this->buildForcedToolSummary($executedToolCalls);
                }
            }
        }

        // Guarantee candidate-profile deep-links are present even when the model
        // wrote the final answer itself (tool-calling path).
        $sanitizedAnswer = $this->appendCandidateResults($sanitizedAnswer, $executedToolCalls, $intentName, $topicSlug);

        // Last-resort recovery: append candidate deep-links if a candidates tool
        // ran, else run the domain tool server-side so candidate_search still
        // returns results + links instead of an empty_response.
        if ($sanitizedAnswer === '') {
            $sanitizedAnswer = $this->recoverEmptyAnswer($intentName, $messages, $topicSlug, $userId, $conversation, $executedToolCalls);
        }

        if ($sanitizedAnswer === '') {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'empty_response',
                'tool_rounds' => $round,
                'model' => $model,
                'validation_outcome' => $lastValidationOutcome,
            ]);

            yield ['event' => 'error', 'data' => ['message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.', 'trace_id' => $traceId, 'trace' => $this->getTrace()]];

            return;
        }

        $executedNames = array_values(array_unique(array_map(
            static fn (array $call): string => (string) ($call['function']['name'] ?? ''),
            $executedToolCalls
        )));

        $this->persistAssistant($messages, $stored, $conversation, (string) $sanitizedAnswer, $finalAnswerResult, [
            'intent' => $intentName,
            'channel' => 'completions',
            'content_format' => 'markdown',
            'tool_rounds' => $round,
            'validation_outcome' => $lastValidationOutcome,
        ]);
        $this->history->saveContext((int) $conversation->id, [
            'last_intent' => $intentName,
            'last_tool' => $lastToolName,
            'last_validation_outcome' => $lastValidationOutcome,
            'tool_rounds' => $round,
            'tools' => $executedNames,
            'updated_at' => now()->toIso8601String(),
        ]);

        $this->observability->emit('chat.turn.end', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'status' => 'success',
            'tool_rounds' => $round,
            'model' => $model,
            'validation_outcome' => $lastValidationOutcome,
            'tool_latency_ms' => (int) ($toolLatencyTotal * 1000),
        ]);

        $this->dispatchLearningEvent(
            traceId: $traceId,
            spanId: $spanId,
            conversationId: (int) $conversation->id,
            turnIndex: $round,
            toolName: $lastToolName,
            toolClassification: $lastToolName !== null
                ? ($this->toolRegistry->classifications()[$lastToolName] ?? 'unknown')
                : null,
            modelName: $model,
            promptTokens: $response['usage']['prompt_tokens'] ?? null,
            completionTokens: $response['usage']['completion_tokens'] ?? null,
            providerLatencyMs: 0,
            toolLatencyMs: $toolLatencyTotal * 1000,
            validationOutcome: $lastValidationOutcome,
            fallbackReasonCategory: null,
            finalStatus: 'success',
        );

        // Populate trace for the final response.
        if ($this->trace['enabled']) {
            $this->trace['response'] = [
                'content_length' => strlen((string) $sanitizedAnswer),
                'content' => $sanitizedAnswer,
                'sources' => $answerSources,
                'raw' => null,
                'error' => null,
            ];
            if ($verbose) {
                $this->trace['response']['raw_model_response'] = $response;
                $this->trace['response']['prompt_messages'] = $enhancedMessages;
            }
        }

        yield ['event' => 'assistant_message', 'data' => array_merge($this->assistantMessageData(
            $sanitizedAnswer,
            $finalAnswerResult,
            $answerSources,
            $executedToolCalls,
        ), [
            'links' => $answerLinks,
            'trace' => $this->getTrace(),
        ])];
    }

    /**
     * Handle a chat completion request with streaming SSE response (no tool calls).
     *
     * Yields events:
     *   - status: {step, message} — progress updates
     *   - assistant_message: {content, sources}
     *   - done: [DONE] — final marker
     *
     * Used when `stream=true` is set on the API request but no `tools`
     * are provided. The LLM returns a plain response and the stream
     * delivers it incrementally.
     *
     * @param  array  $messages  Array of message objects (each with role, content, name).
     * @param  string  $model  Optional model name.
     * @param  float  $temperature  Optional temperature.
     * @param  int|null  $maxTokens  Optional max tokens.
     * @param  string|null  $contextCollection  Optional knowledge collection for RAG grounding.
     * @return \Generator<int, array{event: string, data: mixed}>
     */
    public function completeStream(array $messages, string $model = 'youse', float $temperature = 0.3, ?int $maxTokens = null, ?string $contextCollection = null, ?string $topicSlug = null, ?string $conversationId = null, ?string $userId = null, ?string $guestUuid = null): \Generator
    {
        $traceId = $this->observability->generateTraceId();
        try {
            $conversation = $this->history->resolveConversation($conversationId, $userId, $guestUuid);
            try {
                $this->enforceTopicPersistence($topicSlug, $conversation);
            } catch (\JsonException $e) {
                return response()->json([
                    'status' => 'error',
                    'error' => 'topic_switch_forbidden',
                    'message' => $e->getMessage(),
                ], 400);
            }
            $stored = $this->history->recentMessages((int) $conversation->id);
            $messages = $this->history->merge($messages, $stored);
        } catch (\Throwable $e) {
            yield ['event' => 'error', 'data' => ['message' => 'Failed to resolve conversation: '.$e->getMessage(), 'trace_id' => $traceId]];

            return;
        }

        // Resolve effective topic once: explicit topic_slug, then stored
        // initial_topic, then first-enabled-topic fallback.
        $effectiveTopic = $this->resolveEffectiveTopic($topicSlug, $conversation);

        // Persist the initial topic when a conversation starts with a
        // non-default topic, so subsequent turns in the same thread keep
        // using it instead of falling back to the first-enabled topic.
        if ($topicSlug !== null && $topicSlug !== '') {
            $context = $conversation->context ?? [];
            if (! isset($context['initial_topic'])) {
                $this->history->saveContext((int) $conversation->id, ['initial_topic' => $topicSlug]);
            }
        }

        $spanId = $this->observability->generateSpanId();

        $classification = $this->llmClassifier->classify($messages);
        $intentName = $classification['intent'] ?? 'chat';
        $messages = $this->injectSystemPrompt($messages, $intentName, $classification, $effectiveTopic, $conversation);
        $contextCollection = $contextCollection ?? $this->topicRegistry->resolveCollection($effectiveTopic, [], null);

        $jobPostResponse = $this->tryDeterministicJobPostResponse($classification, $messages, $effectiveTopic);
        if ($jobPostResponse !== null) {
            $answer = $jobPostResponse['answer'];
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
            $this->persistAssistant($messages, $stored, $conversation, $sanitizedAnswer, null, array_merge([
                'intent' => $intentName,
                'channel' => 'completions',
                'content_format' => 'markdown',
            ], $jobPostResponse['meta'] ?? []));
            $this->grounding = ['collection' => $classification['collection'] ?? 'jobvision-chat', 'chunks' => 0];
            yield $this->statusEvent('finalizing', 'پاسخ بر اساس داده‌های ذخیره‌شده آماده شد.');
            yield ['event' => 'assistant_message', 'data' => $this->assistantMessageData(
                $sanitizedAnswer,
                null,
                $this->grounding,
            )];
            yield ['event' => 'done', 'data' => ['message' => '[DONE]']];

            return;
        }

        // Ground with context if RAG is enabled and collection has data
        $enhancedMessages = $this->groundWithContext($messages, $contextCollection, $intentName, $topicSlug);

        // Progress: reviewing the request before any LLM call.
        yield $this->statusEvent('reviewing', 'در حال بررسی درخواست...');

        // Progress: context retrieval result, if RAG produced chunks.
        if ($this->grounding['chunks'] > 0) {
            yield $this->statusEvent('retrieving_context', 'در حال جستجو در منابع مرتبط...');
            yield $this->statusEvent('context_ready', $this->grounding['chunks'].' قطعه یافت شد', [
                'chunks' => $this->grounding['chunks'],
                'collection' => $this->grounding['collection'],
            ]);
        }

        // Progress: composing the answer (no model reasoning is surfaced).
        yield $this->statusEvent('synthesizing', 'در حال آماده‌سازی پاسخ...');

        try {
            $response = $this->llmProvider->complete($enhancedMessages, $model, $temperature, $maxTokens);
        } catch (\Throwable $e) {
            Log::warning('Chat LLM stream completion failed', ['error' => $e->getMessage(), 'model' => $model, 'intent' => $intentName]);
            yield ['event' => 'error', 'data' => ['message' => 'LLM request failed: '.$e->getMessage(), 'trace_id' => $traceId]];

            return;
        }

        $userLang = $this->detectUserLanguage($messages);
        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''), $intentName, $userLang);
        $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, $topicSlug);
        if ($sanitizedAnswer === '') {
            // Reasoning-only content with no tools: try one clean synthesis
            // before giving up.
            $synthesized = $this->forceFinalAnswer($messages, $model, $temperature, $maxTokens);
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay(
                $this->sanitizeAssistantContent($synthesized, $intentName, $userLang),
                $intentName,
                $topicSlug
            );
        }
        if ($sanitizedAnswer === '') {
            yield ['event' => 'error', 'data' => ['message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.', 'trace_id' => $traceId]];

            return;
        }
        $stored = $this->history->recentMessages((int) $conversation->id);
        $messages = $this->history->merge($messages, $stored);

        yield $this->statusEvent('finalizing', 'در حال نگارش پاسخ...');
        yield ['event' => 'assistant_message', 'data' => $this->assistantMessageData(
            $sanitizedAnswer,
            $finalAnswerResult,
            $this->grounding,
        )];
        yield ['event' => 'done', 'data' => ['message' => '[DONE]']];
    }

    /**
     * Deterministic, database-backed answers for job-post intents when schema supports them.
     *
     * @param  array{intent:string,collection:?string,query:?string}  $intent
     * @param  array<int,array<string,mixed>>  $messages
     * @return array{answer:string,meta?:array<string,mixed>}|null
     */
    protected function tryDeterministicJobPostResponse(array $intent, array $messages, ?string $topicSlug = null): ?array
    {
        $intentName = $intent['intent'] ?? 'chat';
        if (! in_array($intentName, ['job_count', 'job_latest', 'job_history', 'job_changes', 'job_application_count', 'job_description', 'job_title_search', 'active_jobs'], true)) {
            return null;
        }

        // Do not answer with job data when the user has selected a topic whose
        // corpus is unrelated to jobs (e.g. company-profile). Same scoping rule
        // as the system-prompt fragment so the two stay consistent.
        if (! $this->intentBelongsToTopic($intentName, $intent['collection'] ?? null, $topicSlug)) {
            return null;
        }

        try {
            $responder = new JobPostChatResponder;
            $result = $responder->respond($intent, $messages);
            if (($result['matched'] ?? false) !== true || ! is_string($result['answer'] ?? null) || trim($result['answer']) === '') {
                return null;
            }

            return [
                'answer' => $result['answer'],
                'meta' => is_array($result['meta'] ?? null) ? $result['meta'] : [],
            ];
        } catch (\Throwable $e) {
            Log::debug('Deterministic job-post response skipped', ['intent' => $intentName, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Build a stable signature for a set of tool calls so that repeated,
     * identical rounds can be detected (the model looping on the same call).
     *
     * Returns an empty string when there are no tool calls.
     *
     * @param  array<int,mixed>  $toolCalls
     */
    private function toolCallSignature(array $toolCalls): string
    {
        if ($toolCalls === []) {
            return '';
        }

        $parts = [];
        foreach ($toolCalls as $call) {
            $function = is_array($call) ? ($call['function'] ?? []) : [];
            $name = (string) ($function['name'] ?? '');
            $args = $function['arguments'] ?? '';

            if (is_array($args)) {
                $args = json_encode($args, JSON_UNESCAPED_UNICODE);
            }

            $parts[] = $name.':'.(is_string($args) ? $args : json_encode($args, JSON_UNESCAPED_UNICODE));
        }

        sort($parts);

        return implode('|', $parts);
    }

    /**
     * Force a final answer from the context gathered so far by calling the
     * provider WITHOUT tools. Used when the model exhausts the round budget
     * or keeps repeating the same tool call without ever producing a final
     * answer — this lets the user still receive a useful reply instead of a
     * hard `tool_loop_limit` error.
     *
     * Returns an empty string on failure so callers can fall back gracefully.
     *
     * @param  array<int,array<string,mixed>>  $messages
     */
    private function forceFinalAnswer(array $messages, string $model, float $temperature, ?int $maxTokens): string
    {
        try {
            $response = $this->llmProvider->complete($messages, $model, $temperature, $maxTokens);

            return (string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? '');
        } catch (\Throwable $e) {
            Log::warning('Forced final synthesis failed', [
                'error_type' => get_class($e),
                'error' => $e->getMessage(),
            ]);

            return '';
        }
    }

    /**
     * Plain completion without tools for deterministic job intents where the
     * stored-data responder did not match. Used in `completeWithTools()` to
     * avoid tool-calling loops for job-related queries.
     *
     * @param  array<int,array<string,mixed>>  $messages
     * @param  array<int,array<string,mixed>>  $stored
     * @param  array{intent:string,collection:?string,query:?string,confidence:float,reasoning:string,suggested_tools:array,extracted_params:array}  $intent
     */
    private function completeWithoutToolsTurn(
        array $messages,
        array $stored,
        mixed $conversation,
        array $intent,
        ?string $contextCollection,
        string $model,
        float $temperature,
        ?int $maxTokens,
        string $traceId,
        string $spanId,
        ?string $userId
    ): JsonResponse {
        $enhancedMessages = $this->groundWithContext($messages, $contextCollection, $intent['intent'] ?? null);

        try {
            $response = $this->llmProvider->complete($enhancedMessages, $model, $temperature, $maxTokens);
        } catch (\Throwable $e) {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'provider_error',
                'model' => $model,
                'error_type' => get_class($e),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to process chat completion: '.$e->getMessage(),
                'error_type' => get_class($e),
            ], 500);
        }

        $intentName = $intent['intent'] ?? 'chat';
        $userLang = $this->detectUserLanguage($messages);
        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''), $intentName, $userLang);
        $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intentName, null);
        if ($sanitizedAnswer === '') {
            // Reasoning-only content with no tools: try one clean synthesis
            // before giving up with a 502.
            $synthesized = $this->forceFinalAnswer($messages, $model, $temperature, $maxTokens);
            $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay(
                $this->sanitizeAssistantContent($synthesized, $intentName, $userLang),
                $intentName,
                null
            );
        }
        if ($sanitizedAnswer === '') {
            $sanitizedAnswer = $this->recoverEmptyAnswer($intent['intent'], $messages, null, $userId, $conversation, []);
        }
        if ($sanitizedAnswer === '') {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'empty_response',
                'tool_rounds' => 0,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'trace' => $this->getTrace(),
            ], 502);
        }

        $this->persistAssistant($messages, $stored, $conversation, $sanitizedAnswer, null, array_merge([
            'intent' => $intent['intent'],
            'channel' => 'completions',
            'content_format' => 'markdown',
            'no_tool' => true,
        ]));
        $this->history->saveContext((int) $conversation->id, [
            'last_intent' => $intent['intent'],
            'last_tool' => null,
            'last_validation_outcome' => 'not_required',
            'tool_rounds' => 0,
            'tools' => [],
            'updated_at' => now()->toIso8601String(),
        ]);

        $this->grounding = ['collection' => $contextCollection, 'chunks' => 0];
        $this->observability->emit('chat.turn.end', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'status' => 'success',
            'tool_rounds' => 0,
            'model' => $model,
            'validation_outcome' => 'not_required',
        ]);

        return $this->formatResponse([
            'choices' => [[
                'message' => ['content' => $sanitizedAnswer],
                'finish_reason' => 'stop',
            ]],
        ], $model, (int) $conversation->id);
    }

    /**
     * Streaming plain completion without tools for deterministic job intents
     * where the stored-data responder did not match. Yields SSE events instead
     * of entering the tool-calling loop.
     *
     * @param  array<int,array<string,mixed>>  $messages
     * @param  array<int,array<string,mixed>>  $stored
     * @param  array{intent:string,collection:?string,query:?string,confidence:float,reasoning:string,suggested_tools:array,extracted_params:array}  $intent
     */
    private function completeWithoutToolsTurnStreaming(
        array $messages,
        array $stored,
        mixed $conversation,
        array $intent,
        ?string $contextCollection,
        string $model,
        float $temperature,
        ?int $maxTokens,
        string $traceId,
        string $spanId,
        ?string $userId
    ): \Generator {
        $enhancedMessages = $this->groundWithContext($messages, $contextCollection, $intent['intent'] ?? null);

        if ($this->grounding['chunks'] > 0) {
            yield $this->statusEvent('retrieving_context', 'در حال جستجو در منابع مرتبط...');
            yield $this->statusEvent('context_ready', $this->grounding['chunks'].' قطعه یافت شد', [
                'chunks' => $this->grounding['chunks'],
                'collection' => $this->grounding['collection'],
            ]);
        }

        yield $this->statusEvent('synthesizing', 'در حال آماده‌سازی پاسخ...');

        try {
            $response = $this->llmProvider->complete($enhancedMessages, $model, $temperature, $maxTokens);
        } catch (\Throwable $e) {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'provider_error',
                'model' => $model,
                'error_type' => get_class($e),
            ]);

            yield ['event' => 'error', 'data' => ['message' => 'LLM request failed: '.$e->getMessage(), 'trace_id' => $traceId]];

            return;
        }

        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
        $sanitizedAnswer = $this->sanitizer->sanitizeForDisplay($answer, $intent['intent'] ?? 'chat', $topicSlug);
        if ($sanitizedAnswer === '') {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'empty_answer',
                'model' => $model,
            ]);

            yield ['event' => 'error', 'data' => ['message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.', 'trace_id' => $traceId]];

            return;
        }

        $this->persistAssistant($messages, $stored, $conversation, $sanitizedAnswer, null, [
            'intent' => $intent['intent'] ?? null,
            'channel' => 'completions',
            'content_format' => 'markdown',
            'tool_rounds' => 0,
            'no_tool' => true,
        ]);
        $this->history->saveContext((int) $conversation->id, [
            'last_intent' => $intent['intent'] ?? null,
            'last_tool' => null,
            'last_validation_outcome' => 'not_required',
            'tool_rounds' => 0,
            'tools' => [],
            'updated_at' => now()->toIso8601String(),
        ]);

        $this->observability->emit('chat.turn.end', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'status' => 'success',
            'tool_rounds' => 0,
            'model' => $model,
            'validation_outcome' => 'not_required',
        ]);

        yield $this->statusEvent('finalizing', 'در حال نوشتن پاسخ...');
        yield ['event' => 'assistant_message', 'data' => $this->assistantMessageData(
            $sanitizedAnswer,
            $finalAnswerResult,
            $this->grounding,
            []
        )];
        yield ['event' => 'done', 'data' => ['message' => '[DONE]']];
    }

    /**
     * Build a canonical, safe progress-status SSE event array.
     *
     * All status text is server-defined and derived only from known pipeline
     * phases and already-safe metadata (chunk counts, allowlisted tool
     * labels). It is never derived from model output or reasoning, so no
     * chain-of-thought can leak through a "progress" label.
     *
     * @param  string  $step  Canonical step id from ProgressStatus::STEPS.
     * @param  string|null  $message  Optional explicit safe message.
     * @param  array  $meta  Optional safe metadata (allowlisted keys only).
     * @return array{event:string, data:array}
     */
    protected function statusEvent(string $step, ?string $message = null, array $meta = []): array
    {
        return [
            'event' => 'status',
            'data' => ProgressStatus::event($step, $message, $meta),
        ];
    }

    /**
     * Resolve the safe, allowlisted display label for a tool name.
     *
     * Unknown tools fall back to a generic, safe label so the UI never shows
     * raw tool names, arguments, or sensitive result bodies.
     */
    protected function toolDisplayLabel(string $tool): string
    {
        return ProgressStatus::toolLabel($tool) ?? 'مرحله بعدی بررسی';
    }

    /**
     * Strip any forbidden reasoning-like fields from a payload before it is
     * emitted to the client or persisted.
     */
    protected function stripReasoningFields(array $payload): array
    {
        return ProgressStatus::stripReasoningFields($payload);
    }

    /**
     * Assert a payload contains no forbidden reasoning fields, throwing if any
     * are found. Used as a runtime guard on emitted/persisted data.
     *
     * @param  string  $context  Short label for error messages.
     *
     * @throws \RuntimeException
     */
    protected function assertNoReasoningFields(array $payload, string $context = 'payload'): void
    {
        foreach (ProgressStatus::FORBIDDEN_FIELDS as $field) {
            if (array_key_exists($field, $payload)) {
                throw new \RuntimeException("Forbidden reasoning field '{$field}' detected in {$context}.");
            }
        }
    }

    protected function sanitizeAssistantContent(string $content, string $intent = 'chat', ?string $userLang = null): string
    {
        if ($this->reasoningGuard === null) {
            $this->reasoningGuard = new ReasoningGuard;
        }

        return $this->reasoningGuard->inspect($content, $intent, $userLang)['content'];
    }

    /**
     * Dispatch a sanitized, provider-neutral learning event.
     */
    protected function dispatchLearningEvent(
        string $traceId,
        string $spanId,
        ?int $conversationId,
        int $turnIndex,
        ?string $toolName,
        ?string $toolClassification,
        ?string $modelName,
        ?int $promptTokens,
        ?int $completionTokens,
        float $providerLatencyMs,
        float $toolLatencyMs,
        ?string $validationOutcome,
        ?string $fallbackReasonCategory,
        string $finalStatus
    ): void {
        if (! config('chat.observability.enabled', true) || ! config('chat.observability.log_learning_events', true)) {
            return;
        }

        try {
            LearningEvent::dispatch(
                traceId: $traceId,
                spanId: $spanId,
                conversationId: $conversationId,
                turnIndex: $turnIndex,
                toolName: $toolName,
                toolClassification: $toolClassification,
                modelName: $modelName,
                providerName: 'mimo',
                promptTokens: $promptTokens,
                completionTokens: $completionTokens,
                providerLatencyMs: $providerLatencyMs,
                toolLatencyMs: $toolLatencyMs,
                validationOutcome: $validationOutcome,
                fallbackReasonCategory: $fallbackReasonCategory,
                finalStatus: $finalStatus,
            );
        } catch (\Throwable $e) {
            Log::debug('Failed to dispatch learning event', ['error_type' => get_class($e)]);
        }
    }

    protected function formatResponse(array $response, string $model, ?int $conversationId = null, array $executedToolCalls = [], ?string $traceId = null, ?array $sources = null, ?array $links = null, ?array $modelSplit = null): JsonResponse
    {
        $content = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
        if ($content === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
                'trace_id' => $traceId,
            ], 502);
        }

        [$summary, $sections] = $this->applyResponseSplit($modelSplit ?? [], $content);

        $message = [
            'role' => 'assistant',
            'content' => $content,
            'content_format' => 'markdown',
        ];
        if ($summary !== '') {
            $message['summary'] = $summary;
        }
        if ($sections !== []) {
            $message['sections'] = $sections;
        }

        // Surface the tool calls so the client can render what was produced.
        // Prefer the calls actually executed during the round-trip; fall back
        // to whatever the final upstream response carried.
        if (! empty($executedToolCalls)) {
            $message['tool_calls'] = $executedToolCalls;
        } elseif (isset($response['choices'][0]['message']['tool_calls'])) {
            $message['tool_calls'] = $response['choices'][0]['message']['tool_calls'];
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $response['id'] ?? uniqid(),
                'object' => 'chat.completion',
                'created' => $response['created'] ?? time(),
                'model' => $response['model'] ?? $model,
                'conversation_id' => $conversationId,
                'sources' => $sources ?? $this->grounding,
                'links' => $links ?? [],
                'choices' => [
                    [
                        'index' => 0,
                        'message' => $message,
                        'finish_reason' => $response['choices'][0]['finish_reason'] ?? 'stop',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Build a server-defined fallback summary when forced synthesis yields no
     * usable content but tool results are available. References only
     * allowlisted tool labels (never raw arguments or result bodies) and never
     * model output, so no chain-of-thought leaks through the fallback answer.
     *
     * @param  array<int,array>  $executedToolCalls
     */
    protected function buildForcedToolSummary(array $executedToolCalls): string
    {
        if ($executedToolCalls === []) {
            return ProgressStatus::DEFAULT_LABEL;
        }

        $labels = [];
        foreach ($executedToolCalls as $call) {
            $name = (string) ($call['function']['name'] ?? '');
            $label = ProgressStatus::toolLabel($name);
            if ($label !== null) {
                $labels[] = $label;
            }
        }
        $labels = array_values(array_unique($labels));

        if ($labels === []) {
            return ProgressStatus::FORCED_SYNTHESIS_FALLBACK;
        }

        return 'پاسخ نهایی بر اساس '.implode(' و ', $labels).' تهیه شد.';
    }

    /**
     * Derive a short summary and optional sections from assistant content when
     * the model did not provide them. The summary is the first sentence(s)
     * up to summary_max_chars; sections are split on ## headings. All
     * deterministic — no model reasoning is ever summarised.
     *
     * @param  string  $content
     * @param  int  $maxChars
     * @return array{summary: string, sections: list<array{title?: string, body: string}>}
     */
    protected function deriveSummarySections(string $content, int $maxChars): array
    {
        $summary = '';
        $sections = [];

        // Split on ## headings for sections
        $parts = preg_split('/\n(?=##\s+)/', $content, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^##\s+(.+)/', $part, $m)) {
                $title = trim($m[1]);
                $body = trim(preg_replace('/^##\s+.+\s*/', '', $part));
                if ($body !== '') {
                    $sections[] = ['title' => $title, 'body' => $body];
                }
            } elseif ($summary === '') {
                $summary = $part;
            }
        }

        // If no sections found, treat whole content as one section-less body
        if ($sections === [] && $content !== '') {
            $summary = $content;
        }

        // Truncate summary to maxChars
        if (mb_strlen($summary) > $maxChars) {
            $summary = mb_substr($summary, 0, $maxChars).'…';
        }

        return ['summary' => $summary, 'sections' => $sections];
    }

    /**
     * Apply the response split: prefer model-provided summary/sections, fall
     * back to server-derived values. Returns [summary, sections].
     *
     * @param  array<string,mixed>  $finalAnswerResult
     * @param  string  $content
     * @return array{0: string, 1: list<array{title?: string, body: string}>}
     */
    protected function applyResponseSplit(array $finalAnswerResult, string $content): array
    {
        $split = config('chat.response_split', []);
        $enabled = $split['enabled'] ?? true;
        $maxChars = (int) ($split['summary_max_chars'] ?? 240);

        if (! $enabled) {
            return ['', []];
        }

        $summary = (string) ($finalAnswerResult['summary'] ?? '');
        $sections = $finalAnswerResult['sections'] ?? [];
        if (! is_array($sections)) {
            $sections = [];
        }

        if ($summary === '' || $sections === []) {
            $derived = $this->deriveSummarySections($content, $maxChars);
            if ($summary === '') {
                $summary = $derived['summary'];
            }
            if ($sections === []) {
                $sections = $derived['sections'];
            }
        }

        return [$summary, $sections];
    }

    /**
     * Build the assistant_message event data array including optional
     * summary/sections when response_split is enabled.
     *
     * @param  string  $content
     * @param  array<string,mixed>  $finalAnswerResult
     * @param  array|null  $sources
     * @param  array|null  $toolCalls
     * @return array<string,mixed>
     */
    protected function assistantMessageData(
        string $content,
        ?array $finalAnswerResult = null,
        ?array $sources = null,
        ?array $toolCalls = null
    ): array {
        [$summary, $sections] = $this->applyResponseSplit($finalAnswerResult ?? [], $content);

        $data = [
            'content' => $content,
            'content_format' => 'markdown',
        ];
        if ($summary !== '') {
            $data['summary'] = $summary;
        }
        if ($sections !== []) {
            $data['sections'] = $sections;
        }
        if ($sources !== null) {
            $data['sources'] = $sources;
        }
        if ($toolCalls !== null) {
            $data['tool_calls'] = $toolCalls;
        }

        return $data;
    }

    /**
     * Persist an assistant turn with optional summary/sections metadata.
     *
     * @param  array  $messages
     * @param  array  $stored
     * @param  ChatConversation  $conversation
     * @param  string  $sanitizedAnswer
     * @param  array<string,mixed>  $finalAnswerResult
     * @param  array<string,mixed>  $extra
     */
    protected function persistAssistant(
        array $messages,
        array $stored,
        ChatConversation $conversation,
        string $sanitizedAnswer,
        ?array $finalAnswerResult = null,
        array $extra = []
    ): void {
        [$summary, $sections] = $this->applyResponseSplit($finalAnswerResult ?? [], $sanitizedAnswer);

        $metadata = array_merge([
            'content_format' => 'markdown',
            'summary' => $summary,
            'sections' => $sections,
        ], $extra);

        $this->history->persist($messages, $stored, $conversation, $sanitizedAnswer, $metadata);
    }
}
