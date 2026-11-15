<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Services\ChatObservability;
use App\Modules\Chat\Services\ToolSanitizer;
use App\Modules\Chat\Tools\ToolRegistry;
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
 */
class ChatQueryService
{
    protected ChatProviderInterface $llmProvider;

    protected IntentParser $intentParser;

    protected PromptBuilder $promptBuilder;

    protected RagRetrieverInterface $retriever;

    protected ConversationHistoryService $history;

    protected ToolRegistry $toolRegistry;

    protected ChatObservability $observability;

    protected ToolSanitizer $sanitizer;

    /**
     * Which knowledge collection grounded the last answer, and how many
     * chunks it contributed. Surfaced in the response as `sources` so the
     * client can show which corpus the answer came from.
     *
     * @var array{collection: ?string, chunks: int}
     */
    protected array $grounding = ['collection' => null, 'chunks' => 0];

    public function __construct(
        ChatProviderInterface $llmProvider,
        IntentParser $intentParser,
        PromptBuilder $promptBuilder,
        RagRetrieverInterface $retriever,
        ConversationHistoryService $history,
        ToolRegistry $toolRegistry,
        ?ChatObservability $observability = null,
        ?ToolSanitizer $sanitizer = null
    ) {
        $this->llmProvider = $llmProvider;
        $this->intentParser = $intentParser;
        $this->promptBuilder = $promptBuilder;
        $this->retriever = $retriever;
        $this->history = $history;
        $this->toolRegistry = $toolRegistry;
        $this->observability = $observability ?? app(ChatObservability::class);
        $this->sanitizer = $sanitizer ?? app(ToolSanitizer::class);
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
     * @param  int  $maxToolRounds  Maximum number of tool-call round trips (default 5).
     * @param  string|null  $toolChoice  Optional tool_choice directive for the first round.
     */
    public function completeWithTools(array $messages, string $model, float $temperature, ?int $maxTokens, array $tools, int $maxToolRounds = 5, ?string $conversationId = null, ?string $userId = null, ?string $toolChoice = null, ?string $contextCollection = null): JsonResponse
    {
        $conversation = $this->history->resolveConversation($conversationId, $userId);
        $stored = $this->history->recentMessages((int) $conversation->id);
        $messages = $this->history->merge($messages, $stored);

        // The intent decides which knowledge collection grounds the answer, so
        // a question about a candidate reaches the `candidates` corpus instead
        // of always hitting job posts.
        $intent = $this->intentParser->classify($messages);

        $matchedCandidateProfile = $this->resolveCandidateSearchProfile($messages, $intent);
        if ($matchedCandidateProfile !== null && $this->toolRegistry->has('candidates')) {
            try {
                $result = $this->toolRegistry->call('candidates', [
                    'job_requirements' => $matchedCandidateProfile['requirements'],
                    'limit' => 5,
                ]);
            } catch (\Throwable $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to search stored candidate profiles: '.$e->getMessage(),
                ], 500);
            }

            $answer = $this->formatCandidateSearchResult($matchedCandidateProfile['profile'], $result);
            $this->history->persist($messages, $stored, $conversation, $answer, [
                'intent' => $intent['intent'],
                'channel' => 'completions',
                'matched_profile' => $matchedCandidateProfile['profile']['title'],
                'content_format' => 'markdown',
                'tool_rounds' => 0,
            ]);

            return $this->formatResponse([
                'choices' => [[
                    'message' => ['content' => $answer],
                    'finish_reason' => 'stop',
                ]],
            ], $model, (int) $conversation->id);
        }

        $jobPostResponse = $this->tryDeterministicJobPostResponse($intent, $messages);
        if ($jobPostResponse !== null) {
            $answer = $jobPostResponse['answer'];
            $this->history->persist($messages, $stored, $conversation, $answer, array_merge([
                'intent' => $intent['intent'] ?? null,
                'channel' => 'completions',
                'content_format' => 'markdown',
            ], $jobPostResponse['meta'] ?? []));
            $this->grounding = ['collection' => $intent['collection'] ?? 'jobvision-chat', 'chunks' => 0];

            return $this->formatResponse([
                'choices' => [[
                    'message' => ['content' => $answer],
                    'finish_reason' => 'stop',
                ]],
            ], $model, (int) $conversation->id);
        }

        $contextCollection = $this->intentParser->resolveCollection($messages, $contextCollection);

        // Ground the prompt with retrieved knowledge BEFORE the tool loop, so
        // a tool-calling turn still sees the same context a plain turn does.
        $enhancedMessages = $this->groundWithContext($messages, $contextCollection);

        try {
            $start = microtime(true);
            $response = $this->llmProvider->completeWithTools($enhancedMessages, $tools, $model, $temperature, $maxTokens, $toolChoice);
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
                'has_tool_calls' => isset($response['choices'][0]['message']['tool_calls']),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to process chat completion: ' . $e->getMessage(),
                'error_type' => get_class($e),
            ], 500);
        }

        $round = 0;
        $executedToolCalls = [];

        while (isset($response['choices'][0]['message']['tool_calls']) && $round < $maxToolRounds) {
            $round++;
            $assistantMessage = $response['choices'][0]['message'];
            $enhancedMessages[] = $assistantMessage;

            foreach ($assistantMessage['tool_calls'] as $toolCall) {
                $function = $toolCall['function'] ?? [];
                $name = $function['name'] ?? '';
                $args = isset($function['arguments'])
                    ? (is_string($function['arguments'])
                        ? json_decode($function['arguments'], true)
                        : $function['arguments'])
                    : [];

                $toolStart = microtime(true);

                try {
                    $result = $this->toolRegistry->call($name, $args);
                } catch (\Throwable $e) {
                    $result = ['error' => $e->getMessage()];
                }

                $toolLatency = microtime(true) - $toolStart;

                $classification = $this->toolRegistry->classifications()[$name] ?? 'unknown';

                $this->observability->emit('chat.tool.execution', [
                    'trace_id' => $traceId,
                    'span_id' => $spanId,
                    'tool' => $name,
                    'classification' => $classification,
                    'latency_ms' => (int) ($toolLatency * 1000),
                    'validation_outcome' => 'success',
                    'round' => $round,
                ]);

                $sanitizedResult = $this->sanitizer->sanitize($result);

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
            }

            // Follow-up rounds must not force another tool call, otherwise the
            // model can never produce the final answer.
            try {
                $start = microtime(true);
                $response = $this->llmProvider->completeWithTools($enhancedMessages, $tools, $model, $temperature, $maxTokens, 'auto');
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
                    'has_tool_calls' => isset($response['choices'][0]['message']['tool_calls']),
                    'round' => $round + 1,
                ]);
            } catch (\Throwable $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'LLM tool loop failed: ' . $e->getMessage(),
                    'error_type' => get_class($e),
                ], 500);
            }
        }

        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
        if ($answer === '') {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'empty_response',
                'tool_rounds' => $round,
            ]);
            return response()->json([
                'status' => 'error',
                'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
            ], 502);
        }
        $this->history->persist($messages, $stored, $conversation, (string) $answer, [
            'intent' => $intent['intent'] ?? null,
            'channel' => 'completions',
            'content_format' => 'markdown',
            'tool_rounds' => $round,
        ]);

        $this->observability->emit('chat.turn.end', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'status' => 'success',
            'tool_rounds' => $round,
            'model' => $model,
        ]);

        return $this->formatResponse($response, $model, (int) $conversation->id, $executedToolCalls);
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
    public function complete(array $messages, string $model, float $temperature, ?int $maxTokens, ?string $conversationId = null, ?string $userId = null, ?string $contextCollection = null, ?array $tools = null, ?string $toolChoice = null): JsonResponse
    {
        $tools = $this->resolveTools($tools);

        if (! empty($tools)) {
            return $this->completeWithTools(
                messages: $messages,
                model: $model,
                temperature: $temperature,
                maxTokens: $maxTokens,
                tools: $tools,
                maxToolRounds: (int) config('chat.tools.max_rounds', 5),
                conversationId: $conversationId,
                userId: $userId,
                toolChoice: $toolChoice,
                contextCollection: $contextCollection,
            );
        }

        $conversation = $this->history->resolveConversation($conversationId, $userId);
        $stored = $this->history->recentMessages((int) $conversation->id);
        $messages = $this->history->merge($messages, $stored);

        $traceId = $this->observability->generateTraceId();
        $spanId = $this->observability->generateSpanId();

        $this->observability->emit('chat.turn.start', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'conversation_id' => (int) $conversation->id,
            'user_id' => $userId,
            'model' => $model,
            'tool_count' => 0,
        ]);

        // Parse intent for metrics/routing (does not alter flow for chat-only queries).
        $intent = $this->intentParser->classify($messages);

        $jobPostResponse = $this->tryDeterministicJobPostResponse($intent, $messages);
        if ($jobPostResponse !== null) {
            $answer = $jobPostResponse['answer'];
            $this->history->persist($messages, $stored, $conversation, $answer, array_merge([
                'intent' => $intent['intent'] ?? null,
                'channel' => 'completions',
                'content_format' => 'markdown',
            ], $jobPostResponse['meta'] ?? []));
            $this->grounding = ['collection' => $intent['collection'] ?? 'jobvision-chat', 'chunks' => 0];

            return $this->formatResponse([
                'choices' => [[
                    'message' => ['content' => $answer],
                    'finish_reason' => 'stop',
                ]],
            ], $model, (int) $conversation->id);
        }

        $contextCollection = $this->intentParser->resolveCollection($messages, $contextCollection);

        $enhancedMessages = $this->groundWithContext($messages, $contextCollection);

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
            Log::warning('Chat LLM completion failed', ['error' => $e->getMessage(), 'model' => $model, 'intent' => $intent['intent'] ?? null]);
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to process chat completion: ' . $e->getMessage(),
                'error_type' => get_class($e),
            ], 500);
        }

        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
        if ($answer === '') {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'empty_response',
                'tool_rounds' => 0,
            ]);
            return response()->json([
                'status' => 'error',
                'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
            ], 502);
        }
        $this->history->persist($messages, $stored, $conversation, (string) $answer, [
            'intent' => $intent['intent'] ?? null,
            'channel' => 'completions',
        ]);

        $this->observability->emit('chat.turn.end', [
            'trace_id' => $traceId,
            'span_id' => $spanId,
            'status' => 'success',
            'tool_rounds' => 0,
            'model' => $model,
        ]);

        return $this->formatResponse($response, $model, (int) $conversation->id);
    }

    /**
     * Handle a RAG-grounded chat query (the "2nd prompt" shape: collection_id + top_k).
     */
    public function completeWithCollection(array $messages, string $model, string $collectionName, int $topK, float $temperature = 0.3, ?int $maxTokens = null, ?string $conversationId = null, ?string $userId = null): JsonResponse
    {
        $intent = $this->intentParser->classify($messages);

        $conversation = $this->history->resolveConversation($conversationId, $userId);
        $stored = $this->history->recentMessages((int) $conversation->id);
        $messages = $this->history->merge($messages, $stored);

        $traceId = $this->observability->generateTraceId();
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
            $this->history->persist($messages, $stored, $conversation, $answer, array_merge([
                'intent' => $intent['intent'] ?? null,
                'channel' => 'query',
                'collection_id' => $collectionName,
                'content_format' => 'markdown',
            ], $jobPostResponse['meta'] ?? []));
            $this->grounding = ['collection' => $collectionName, 'chunks' => 0];

            return $this->formatResponse([
                'choices' => [[
                    'message' => ['content' => $answer],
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
                    'message' => 'Failed to process chat query: ' . $e->getMessage(),
                    'error_type' => get_class($e),
                ], 500);
            }

            $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
            if ($answer === '') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
                ], 502);
            }
            $this->history->persist($messages, $stored, $conversation, (string) $answer, [
                'intent' => $intent['intent'] ?? null,
                'channel' => 'query',
            ]);

            return $this->formatResponse($response, $model, (int) $conversation->id);
        }

        $query = $lastUserMessage['content'] ?? '';

        // Two-step retrieval: fetch chunks, then validate confidence
        $chunks = $this->promptBuilder->retrieveContext($collectionName, $query, $topK);
        $hasValidContext = $this->promptBuilder->validateContextConfidence($chunks);
        $ragContext = '';

        $this->grounding = ['collection' => $collectionName, 'chunks' => count($chunks)];

        if ($hasValidContext) {
            $ragContext = $this->promptBuilder->formatContext($chunks);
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
                'message' => 'Failed to process chat query: ' . $e->getMessage(),
                'error_type' => get_class($e),
            ], 500);
        }

        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
        if ($answer === '') {
            $this->observability->emit('chat.turn.end', [
                'trace_id' => $traceId,
                'span_id' => $spanId,
                'status' => 'empty_response',
                'tool_rounds' => 0,
            ]);
            return response()->json([
                'status' => 'error',
                'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
            ], 502);
        }
        $this->history->persist($messages, $stored, $conversation, (string) $answer, [
            'intent' => $intent['intent'] ?? null,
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
     * Inject retrieved knowledge into the messages when the corpus has rows
     * and the last user turn is usable as a query.
     *
     * Both the plain chat path and the tool-calling path ground their
     * messages here, so a tool-calling turn sees the same context.
     */
    protected function groundWithContext(array $messages, ?string $contextCollection = null): array
    {
        $contextCollection = $this->intentParser->resolveCollection($messages, $contextCollection);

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

        $ragContext = $this->promptBuilder->formatContext($chunks);

        if ($ragContext === '') {
            return $messages;
        }

        return $this->promptBuilder->injectContext($messages, $ragContext);
    }

    /**
     * Resolve the tool set for a request.
     *
     * A caller-supplied `tools` array wins. Otherwise the server-side
     * registry is used when chat tools are enabled — the LLM then sees the
     * registered tools and may request a tool call.
     *
     * @param  array<int,array<string,mixed>>|null  $tools
     * @return array<int,array<string,mixed>>
     */
    protected function resolveTools(?array $tools): array
    {
        if (! empty($tools)) {
            return $tools;
        }

        if (! config('chat.tools.enabled', true)) {
            return [];
        }

        return $this->toolRegistry->definitions();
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

    protected function formatResponse(array $response, string $model, ?int $conversationId = null, array $executedToolCalls = []): JsonResponse
    {
        $content = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
        if ($content === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.',
            ], 502);
        }

        $message = [
            'role' => 'assistant',
            'content' => $content,
            'content_format' => 'markdown',
        ];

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
                'sources' => $this->grounding,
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

    protected function sanitizeAssistantContent(string $content): string
    {
        $content = preg_replace('/<(think|analysis|internal)>.*?(?:<\/\1>|$)/isu', '', $content) ?? $content;
        $content = preg_replace('/\*\*think:\s*.*?\*\*/isu', '', $content) ?? $content;
        $content = trim($content);

        if (preg_match('/^\s*(?:#{1,6}\s*)?(?:\*\*)?(?:internal monologue|monologue|reasoning|analysis|thinking|the user asks|the user|we need to|i need to|let(?:\'|’)s (?:call|think)|step\s+\d+|phase\s+\d+|round\s+\d+|مرحله(?:‌ای)? که انجام می‌دهم|استدلال)(?:\*\*)?(?:\s*[:：.]|\s|$)/iu', $content)) {
            $finalMarker = '/(?:final answer|the actual answer|final response|answer\s*[:：]|پاسخ نهایی|پاسخ پایانی|نتیجه نهایی)\s*/iu';
            if (preg_match_all($finalMarker, $content, $matches, PREG_OFFSET_CAPTURE) > 0) {
                $lastMarker = end($matches[0]);
                $content = substr($content, $lastMarker[1]);
            } else {
                return '';
            }
        }

        return trim($content);
    }

    /**
     * Resolve a registered role profile only for candidate-search turns.
     *
     * @param array<string,mixed> $intent
     * @return array{profile: array<string,mixed>, requirements: array<int,array<string,mixed>>}|null
     */
    protected function resolveCandidateSearchProfile(array $messages, array $intent): ?array
    {
        if (($intent['intent'] ?? null) !== 'candidate_search') {
            return null;
        }

        $lastUserMessage = $this->getLastUserMessage($messages);
        if ($lastUserMessage === null) {
            return null;
        }

        $profile = JobProfileRegistry::matchFromMessage((string) ($lastUserMessage['content'] ?? ''));
        if ($profile === false) {
            return null;
        }

        $requirements = JobProfileRegistry::getRequirements($profile['title']);
        if ($requirements === []) {
            return null;
        }

        return ['profile' => $profile, 'requirements' => $requirements];
    }

    /**
     * Build a deterministic, auditable first-pass report from candidate evidence.
     *
     * @param array<string,mixed> $profile
     * @param array<string,mixed> $result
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
        $lines[] = '## نتایج بازیابی اولیه (نه تأیید صلاحیت)';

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

    protected function getLastUserMessage(array $messages): ?array
    {
        $userMessages = array_filter($messages, fn ($m) => ($m['role'] ?? '') === 'user');
        if (empty($userMessages)) {
            return null;
        }

        return end($userMessages);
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
    public function completeWithToolsStreaming(array $messages, string $model, float $temperature, ?int $maxTokens, array $tools, int $maxToolRounds = 5, ?string $conversationId = null, ?string $userId = null, ?string $toolChoice = null, ?string $contextCollection = null): \Generator
    {
        $matchedCandidateProfile = null;
        try {
$conversation = $this->history->resolveConversation($conversationId, $userId);
        $stored = $this->history->recentMessages((int) $conversation->id);
        $messages = $this->history->merge($messages, $stored);

        $traceId = $this->observability->generateTraceId();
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

            $intent = $this->intentParser->classify($messages);
            $contextCollection = $this->intentParser->resolveCollection($messages, $contextCollection);
            $matchedCandidateProfile = $this->resolveCandidateSearchProfile($messages, $intent);

            $jobPostResponse = $this->tryDeterministicJobPostResponse($intent, $messages);
            if ($jobPostResponse !== null) {
                $answer = $jobPostResponse['answer'];
                $this->history->persist($messages, $stored, $conversation, $answer, array_merge([
                    'intent' => $intent['intent'] ?? null,
                    'channel' => 'completions',
                    'content_format' => 'markdown',
                ], $jobPostResponse['meta'] ?? []));
                $this->grounding = ['collection' => $intent['collection'] ?? 'jobvision-chat', 'chunks' => 0];
                yield ['event' => 'status', 'data' => ['step' => 'finalizing', 'message' => 'پاسخ بر اساس داده‌های ذخیره‌شده آماده شد.']];
                yield ['event' => 'assistant_message', 'data' => [
                    'content' => $answer,
                    'content_format' => 'markdown',
                    'sources' => $this->grounding,
                    'tool_calls' => [],
                ]];
                yield ['event' => 'done', 'data' => ['message' => '[DONE]']];
                return;
            }

            if (($intent['intent'] ?? null) === 'candidate_search') {
                $enhancedMessages = $messages;
                yield ['event' => 'status', 'data' => [
                    'step' => 'preparing_candidate_search',
                    'message' => 'در حال آماده‌سازی جست‌وجو در پروفایل‌های ذخیره‌شده...',
                ]];
            } else {
                $enhancedMessages = $this->groundWithContext($messages, $contextCollection);

                if ($this->grounding['chunks'] > 0) {
                    yield ['event' => 'status', 'data' => [
                        'step' => 'context_ready',
                        'chunks' => $this->grounding['chunks'],
                        'collection' => $this->grounding['collection'],
                        'message' => $this->grounding['chunks'].' قطعه یافت شد',
                    ]];
                }
            }
        } catch (\Throwable $e) {
            yield ['event' => 'error', 'data' => ['message' => 'Failed to initialize conversation: '.$e->getMessage()]];

            return;
        }

        if ($matchedCandidateProfile !== null) {
            if (! $this->toolRegistry->has('candidates')) {
                yield ['event' => 'error', 'data' => ['message' => 'جست‌وجوی پروفایل‌های کارجو پیکربندی نشده است.']];

                return;
            }

            $arguments = [
                'job_requirements' => $matchedCandidateProfile['requirements'],
                'limit' => 5,
            ];
            $toolCallId = 'candidate-search-'.$conversation->id;

            yield ['event' => 'tool_execution_start', 'data' => [
                'tool' => 'candidates',
                'args' => $arguments,
                'id' => $toolCallId,
            ]];

            try {
                $result = $this->toolRegistry->call('candidates', $arguments);
            } catch (\Throwable $e) {
                yield ['event' => 'error', 'data' => ['message' => 'جست‌وجوی پروفایل‌های ذخیره‌شده ناموفق بود: '.$e->getMessage()]];

                return;
            }

            yield ['event' => 'tool_execution_end', 'data' => [
                'tool' => 'candidates',
                'result' => $result,
                'id' => $toolCallId,
            ]];

            $answer = $this->formatCandidateSearchResult($matchedCandidateProfile['profile'], $result);
            $this->history->persist($messages, $stored, $conversation, $answer, [
                'intent' => $intent['intent'] ?? null,
                'channel' => 'completions',
                'matched_profile' => $matchedCandidateProfile['profile']['title'],
                'content_format' => 'markdown',
                'tool_rounds' => 0,
            ]);

            yield ['event' => 'status', 'data' => ['step' => 'finalizing', 'message' => 'آمار و شواهد جست‌وجو آماده شد.']];
            yield ['event' => 'assistant_message', 'data' => [
                'content' => $answer,
                'content_format' => 'markdown',
                'sources' => $this->grounding,
                'tool_calls' => [[
                    'id' => $toolCallId,
                    'type' => 'function',
                    'function' => ['name' => 'candidates', 'arguments' => json_encode($arguments, JSON_UNESCAPED_UNICODE)],
                    'result' => $result,
                ]],
            ]];
            yield ['event' => 'done', 'data' => ['message' => '[DONE]']];

            return;
        }

        yield ['event' => 'status', 'data' => ['step' => 'analyzing_request', 'message' => 'در حال تبدیل درخواست به معیارهای جست‌وجو...']];

        try {
            $response = $this->llmProvider->completeWithTools($enhancedMessages, $tools, $model, $temperature, $maxTokens, $toolChoice);
        } catch (\Throwable $e) {
            yield ['event' => 'error', 'data' => ['message' => 'LLM request failed: '.$e->getMessage()]];

            return;
        }

        $round = 0;
        $executedToolCalls = [];

        while (isset($response['choices'][0]['message']['tool_calls']) && $round < $maxToolRounds) {
            $round++;
            $assistantMessage = $response['choices'][0]['message'];
            $enhancedMessages[] = $assistantMessage;

            foreach ($assistantMessage['tool_calls'] as $toolCall) {
                $function = $toolCall['function'] ?? [];
                $name = $function['name'] ?? '';
                $args = isset($function['arguments'])
                    ? (is_string($function['arguments'])
                        ? json_decode($function['arguments'], true)
                        : $function['arguments'])
                    : [];

                if ($round === 1 && isset($assistantMessage['tool_calls'][0]['function']['name']) && $assistantMessage['tool_calls'][0]['function']['name'] === $name) {
                    yield ['event' => 'status', 'data' => ['step' => 'executing tool', 'tool' => $name, 'message' => 'در حال اجرای '.$name.'...']];
                }

                yield ['event' => 'tool_execution_start', 'data' => [
                    'tool' => $name,
                    'args' => $args,
                    'id' => $toolCall['id'] ?? '',
                ]];

                try {
                    $result = $this->toolRegistry->call($name, $args);
                } catch (\Throwable $e) {
                    $result = ['error' => $e->getMessage()];
                }

                yield ['event' => 'tool_execution_end', 'data' => [
                    'tool' => $name,
                    'result' => $result,
                    'id' => $toolCall['id'] ?? '',
                ]];

                $executedToolCalls[] = [
                    'id' => $toolCall['id'] ?? '',
                    'type' => $toolCall['type'] ?? 'function',
                    'function' => [
                        'name' => $name,
                        'arguments' => is_string($function['arguments'] ?? '') ? $function['arguments'] : json_encode($args, JSON_UNESCAPED_UNICODE),
                    ],
                    'result' => $result,
                ];

                $enhancedMessages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $toolCall['id'] ?? '',
                    'content' => json_encode($result, JSON_UNESCAPED_UNICODE),
                ];
            }

            if ($round < $maxToolRounds) {
                yield ['event' => 'status', 'data' => ['step' => 'preparing_answer', 'message' => 'در حال آماده‌سازی پاسخ نهایی...']];
            }

            // Follow-up rounds must not force another tool call, otherwise the
            // model can never produce the final answer.
            try {
                $response = $this->llmProvider->completeWithTools($enhancedMessages, $tools, $model, $temperature, $maxTokens, 'auto');
            } catch (\Throwable $e) {
                yield ['event' => 'error', 'data' => ['message' => 'LLM tool loop failed: '.$e->getMessage()]];

                return;
            }
        }

        yield ['event' => 'status', 'data' => ['step' => 'finalizing', 'message' => 'در حال نوشتن پاسخ...']];

        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
        if ($answer === '') {
            yield ['event' => 'error', 'data' => ['message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.']];

            return;
        }
        $this->history->persist($messages, $stored, $conversation, (string) $answer, [
            'intent' => $intent['intent'] ?? null,
            'channel' => 'completions',
            'tool_rounds' => $round,
        ]);

        yield ['event' => 'assistant_message', 'data' => [
            'content' => $answer,
            'content_format' => 'markdown',
            'sources' => $this->grounding,
            'tool_calls' => $executedToolCalls,
        ]];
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
     * @param array $messages Array of message objects (each with role, content, name).
     * @param string $model Optional model name.
     * @param float $temperature Optional temperature.
     * @param int|null $maxTokens Optional max tokens.
     * @param string|null $contextCollection Optional knowledge collection for RAG grounding.
     * @return \Generator<int, array{event: string, data: mixed}>
     */
    public function completeStream(array $messages, string $model = 'youse', float $temperature = 0.3, ?int $maxTokens = null, ?string $contextCollection = null): \Generator
    {
        try {
            $conversation = $this->history->resolveConversation(null, null);
            $stored = $this->history->recentMessages((int) $conversation->id);
            $messages = $this->history->merge($messages, $stored);
        } catch (\Throwable $e) {
            yield ['event' => 'error', 'data' => ['message' => 'Failed to resolve conversation: ' . $e->getMessage()]];

            return;
        }

        $intent = $this->intentParser->classify($messages);
        $contextCollection = $this->intentParser->resolveCollection($messages, $contextCollection);

        $jobPostResponse = $this->tryDeterministicJobPostResponse($intent, $messages);
        if ($jobPostResponse !== null) {
            $answer = $jobPostResponse['answer'];
            $this->history->persist($messages, $stored, $conversation, $answer, array_merge([
                'intent' => $intent['intent'] ?? null,
                'channel' => 'completions',
                'content_format' => 'markdown',
            ], $jobPostResponse['meta'] ?? []));
            $this->grounding = ['collection' => $intent['collection'] ?? 'jobvision-chat', 'chunks' => 0];
            yield ['event' => 'status', 'data' => ['step' => 'finalizing', 'message' => 'پاسخ بر اساس داده‌های ذخیره‌شده آماده شد.']];
            yield ['event' => 'assistant_message', 'data' => [
                'content' => $answer,
                'content_format' => 'markdown',
                'sources' => $this->grounding,
            ]];
            yield ['event' => 'done', 'data' => ['message' => '[DONE]']];

            return;
        }

        // Ground with context if RAG is enabled and collection has data
        $enhancedMessages = $this->groundWithContext($messages, $contextCollection);

        // Progress: analyzing request
        yield ['event' => 'status', 'data' => ['step' => 'analyzing', 'message' => 'در حال تحلیل درخواست...']];

        // Progress: retrieving context if RAG is used
        if ($this->grounding['chunks'] > 0) {
            yield ['event' => 'status', 'data' => ['step' => 'context', 'chunks' => $this->grounding['chunks'], 'collection' => $this->grounding['collection'], 'message' => $this->grounding['chunks'] . ' قطعه یافت شد']];
        }

        // Progress: thinking/generating
        yield ['event' => 'status', 'data' => ['step' => 'preparing_answer', 'message' => 'در حال آماده‌سازی پاسخ نهایی...']];

        try {
            $response = $this->llmProvider->complete($enhancedMessages, $model, $temperature, $maxTokens);
        } catch (\Throwable $e) {
            Log::warning('Chat LLM stream completion failed', ['error' => $e->getMessage(), 'model' => $model, 'intent' => $intent['intent'] ?? null]);
            yield ['event' => 'error', 'data' => ['message' => 'LLM request failed: ' . $e->getMessage()]];

            return;
        }

        $answer = $this->sanitizeAssistantContent((string) ($response['choices'][0]['message']['content'] ?? $response['content'] ?? ''));
        if ($answer === '') {
            yield ['event' => 'error', 'data' => ['message' => 'پاسخ نهایی قابل‌ارائه تولید نشد؛ لطفاً دوباره تلاش کنید.']];

            return;
        }
        $stored = $this->history->recentMessages((int) $conversation->id);
        $messages = $this->history->merge($messages, $stored);

        yield ['event' => 'status', 'data' => ['step' => 'finalizing', 'message' => 'در حال نگارش پاسخ...']];
        yield ['event' => 'assistant_message', 'data' => [
            'content' => $answer,
            'content_format' => 'markdown',
            'sources' => $this->grounding,
        ]];
        yield ['event' => 'done', 'data' => ['message' => '[DONE]']];
    }

    /**
     * Deterministic, database-backed answers for job-post intents when schema supports them.
     *
     * @param array{intent:string,collection:?string,query:?string} $intent
     * @param array<int,array<string,mixed>> $messages
     * @return array{answer:string,meta?:array<string,mixed>}|null
     */
    protected function tryDeterministicJobPostResponse(array $intent, array $messages): ?array
    {
        $intentName = $intent['intent'] ?? 'chat';
        if (! in_array($intentName, ['job_count', 'job_latest', 'job_history', 'job_changes', 'job_application_count', 'job_description', 'job_title_search', 'active_jobs'], true)) {
            return null;
        }

        try {
            $responder = new JobPostChatResponder();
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

}
