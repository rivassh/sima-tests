<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Tools\ToolRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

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

    protected JobProfileRegistry $profiles;

    protected PromptBuilder $promptBuilder;

    protected RagRetrieverInterface $retriever;

    protected ConversationHistoryService $history;

    protected ToolRegistry $toolRegistry;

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
        JobProfileRegistry $profiles
    ) {
        $this->llmProvider = $llmProvider;
        $this->intentParser = $intentParser;
        $this->promptBuilder = $promptBuilder;
        $this->retriever = $retriever;
        $this->history = $history;
        $this->toolRegistry = $toolRegistry;
        $this->profiles = $profiles;
    }

    /**
     * Strip monologue/reasoning content from assistant responses.
     *
     * Removes internal monologue, thinking tags, reasoning keywords, and other
     * content that should not appear in final user-facing responses.
     *
     * @param string $content
     * @return string
     */
    protected function stripMonologue(string $content): string
    {
        // Strip thinking tags
        $content = preg_replace('/<think[^>]*>.*?<\/think>/s', '', $content);

        // Strip any keywords that indicate internal monologue
        $keywords = [
            'reasoning',
            'thinking',
            'monologue',
            'step by step',
            'let me think',
            'as I understand',
            'based on my analysis',
            'from my perspective',
        ];

        foreach ($keywords as $keyword) {
            $pattern = '/\b' . preg_quote($keyword, '/') . '\b.*?(?=\\n\\n|$)/i';
            $content = preg_replace($pattern, '', $content);
        }

        return trim($content);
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
        $contextCollection = $this->intentParser->resolveCollection($messages, $contextCollection);

        // Ground the prompt with retrieved knowledge BEFORE the tool loop, so
        // a tool-calling turn still sees the same context a plain turn does.
        $enhancedMessages = $this->groundWithContext($messages, $contextCollection);

        // --- Auto-inject JobProfileRegistry requirements for candidate_search ---
        // When user asks "find laboratory technician candidate", auto-populate
        // job_requirements from a pre-seeded profile so the LLM doesn't ask
        // the user to extract a requirements matrix manually.
        if ($intent['intent'] ?? null === 'candidate_search') {
            $lastUserMessage = $this->getLastUserMessage($messages);
            if ($lastUserMessage) {
                $matchedProfile = JobProfileRegistry::matchFromMessage($lastUserMessage['content'] ?? '');
                if ($matchedProfile) {
                    $reqArray = JobProfileRegistry::getRequirements($matchedProfile['title']);
                    if (! empty($reqArray)) {
                        $requirementsText = 'Job requirements for this candidate search:
';
                        foreach ($reqArray as $i => $req) {
                            $priorityMap = ['required' => 'Required', 'important' => 'Important', 'nice_to_have' => 'Nice to have'];
                            $priority = $priorityMap[$req['priority'] ?? 'required'] ?? 'Required';
                            $cat = ucfirst($req['category'] ?? 'technical');
                            $skill = $req['skill'] ?? 'skill';
                            $exp = $req['min_experience'] !== null ? 'min. '.$req['min_experience'].' yr exp' : 'no exp requirement';
                            $requirementsText .= '- '.($i + 1).'. '.$skill.' ['.$priority.'] ('.$cat.'): '.$exp."\n";
                        }
                        $enhancedMessages[] = [
                            'role' => 'developer',
                            'content' => "You are searching for candidates for the role matched to the user's request. Use the following pre-defined job requirements matrix when calling the `candidates` tool. Do NOT ask the user to provide requirements — use these exact arguments:
".trim($requirementsText).'
IMPORTANT: The candidates tool expects a `job_requirements` array where each item has `skill`, `weight` (0-1), `priority` (required/important/nice_to_have), `category` (technical/cultural/experience), and `min_experience` (integer or null). Fill these fields from the requirements above. Return candidates sorted by relevance_score. Do not include any text outside the tool call.',
                        ];
                    }
                }
            }
        }
        // -----------------------------------------------------------------

        try {
            $response = $this->llmProvider->completeWithTools($enhancedMessages, $tools, $model, $temperature, $maxTokens, $toolChoice);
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

                try {
                    $result = $this->toolRegistry->call($name, $args);
                } catch (\Throwable $e) {
                    $result = ['error' => $e->getMessage()];
                }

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

            // Follow-up rounds must not force another tool call, otherwise the
            // model can never produce the final answer.
            try {
                $response = $this->llmProvider->completeWithTools($enhancedMessages, $tools, $model, $temperature, $maxTokens, 'auto');
            } catch (\Throwable $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'LLM tool loop failed: ' . $e->getMessage(),
                    'error_type' => get_class($e),
                ], 500);
            }
        }

        $answer = $this->stripMonologue($response['choices'][0]['message']['content'] ?? $response['content'] ?? '');
        $this->history->persist($messages, $stored, $conversation, (string) $answer, [
            'intent' => $intent['intent'] ?? null,
            'channel' => 'completions',
            'tool_rounds' => $round,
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

        // Parse intent for metrics/routing (does not alter flow for chat-only queries).
        $intent = $this->intentParser->classify($messages);

        $contextCollection = $this->intentParser->resolveCollection($messages, $contextCollection);

        $enhancedMessages = $this->groundWithContext($messages, $contextCollection);

        try {
            $response = $this->llmProvider->complete($enhancedMessages, $model, $temperature, $maxTokens);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to process chat completion: ' . $e->getMessage(),
                'error_type' => get_class($e),
            ], 500);
        }

        $answer = $this->stripMonologue($response['choices'][0]['message']['content'] ?? $response['content'] ?? '');
        $this->history->persist($messages, $stored, $conversation, (string) $answer, [
            'intent' => $intent['intent'] ?? null,
            'channel' => 'completions',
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

        $lastUserMessage = $this->getLastUserMessage($messages);

        if (! $lastUserMessage) {
            $this->grounding = ['collection' => $collectionName, 'chunks' => 0];

            try {
                $response = $this->llmProvider->complete($messages, $model, $temperature, $maxTokens);
            } catch (\Throwable $e) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to process chat query: ' . $e->getMessage(),
                    'error_type' => get_class($e),
                ], 500);
            }

            $answer = $response['choices'][0]['message']['content'] ?? $response['content'] ?? '';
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
            $response = $this->llmProvider->complete($enhancedMessages, $model, $temperature, $maxTokens);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to process chat query: ' . $e->getMessage(),
                'error_type' => get_class($e),
            ], 500);
        }

        $answer = $response['choices'][0]['message']['content'] ?? $response['content'] ?? '';
        $this->history->persist($messages, $stored, $conversation, (string) $answer, [
            'intent' => $intent['intent'] ?? null,
            'channel' => 'query',
            'collection_id' => $collectionName,
            'retrieved_chunks' => count($chunks),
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
        $content = $response['choices'][0]['message']['content'] ?? $response['content'] ?? '';
        $cleanContent = $this->stripMonologue($content);
        $message = [
            'role' => 'assistant',
            'content' => $cleanContent,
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
try {
            $conversation = $this->history->resolveConversation($conversationId, $userId);
            $stored = $this->history->recentMessages((int) $conversation->id);
            $messages = $this->history->merge($messages, $stored);

            $intent = $this->intentParser->classify($messages);
            $contextCollection = $this->intentParser->resolveCollection($messages, $contextCollection);

            yield ['event' => 'status', 'data' => ['step' => 'retrieving context', 'message' => 'در حال جستجوی داده‌ها...']];

            if ($intent['intent'] ?? null !== 'candidate_search') {
                $enhancedMessages = $this->groundWithContext($messages, $contextCollection);

                if ($this->grounding['chunks'] > 0) {
                    yield ['event' => 'status', 'data' => ['step' => 'context ready', 'chunks' => $this->grounding['chunks'], 'collection' => $this->grounding['collection'], 'message' => $this->grounding['chunks'].' قطعه یافت شد']];
                }

                // --- Auto-inject JobProfileRegistry requirements ---
                // When user asks "find laboratory technician candidate", auto-populate
                // job_requirements from a pre-seeded profile so the LLM doesn't ask
                // the user to provide the requirements matrix manually.
                $lastUserMessage = $this->getLastUserMessage($messages);
                if ($lastUserMessage) {
                    $matchedProfile = JobProfileRegistry::matchFromMessage($lastUserMessage['content'] ?? '');
                    if ($matchedProfile) {
                        $reqArray = JobProfileRegistry::getRequirements($matchedProfile['title']);
                        if (! empty($reqArray)) {
                            // Build human-readable requirements text
                            $requirementsText = 'Job requirements for this candidate search:
';
                            foreach ($reqArray as $i => $req) {
                                $priorityMap = ['required' => 'Required', 'important' => 'Important', 'nice_to_have' => 'Nice to have'];
                                $priority = $priorityMap[$req['priority'] ?? 'required'] ?? 'Required';
                                $cat = ucfirst($req['category'] ?? 'technical');
                                $skill = $req['skill'] ?? 'skill';
                                $exp = $req['min_experience'] !== null ? 'min. '.$req['min_experience'].' yr exp' : 'no exp requirement';
                                $requirementsText .= '- '.($i + 1).'. '.$skill.' ['.$priority.'] ('.$cat.'): '.$exp."\n";
                            }
                            // Inject as a developer/system message so the LLM knows
                            // exactly what job_requirements to use — it never asks the user.
                            $enhancedMessages[] = [
                                'role' => 'developer',
                                'content' => "You are searching for candidates for the role matched to the user's request. Use the following pre-defined job requirements matrix when calling the `candidates` tool. Do NOT ask the user to provide requirements — use these exact arguments:
".trim($requirementsText).'
IMPORTANT: The candidates tool expects a `job_requirements` array where each item has `skill`, `weight` (0-1), `priority` (required/important/nice_to_have), `category` (technical/cultural/experience), and `min_experience` (integer or null). Fill these fields from the requirements above. Return candidates sorted by relevance_score. Do not include any text outside the tool call.',
                            ];

                            yield ['event' => 'status', 'data' => ['step' => 'analyzing request', 'message' => 'در حال تحلیل درخواست...'.($matchedProfile['title'] ?? '')]];
                        }
                    }
                }
                // -----------------------------------------------------------------
            } else {
                $enhancedMessages = $messages;
            }
        } catch (\Throwable $e) {
            yield ['event' => 'error', 'data' => ['message' => 'Failed to initialize conversation: '.$e->getMessage()]];

            return;
        }

        yield ['event' => 'status', 'data' => ['step' => 'thinking', 'message' => 'در حال تفکر...']];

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
                yield ['event' => 'status', 'data' => ['step' => 'thinking', 'message' => 'در حال تفکر...']];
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

        $answer = $this->stripMonologue($response['choices'][0]['message']['content'] ?? $response['content'] ?? '');
        $this->history->persist($messages, $stored, $conversation, (string) $answer, [
            'intent' => $intent['intent'] ?? null,
            'channel' => 'completions',
            'tool_rounds' => $round,
        ]);

        yield ['event' => 'assistant_message', 'data' => [
            'content' => $answer,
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

        // Ground with context if RAG is enabled and collection has data
        $enhancedMessages = $this->groundWithContext($messages, $contextCollection);

        // Progress: analyzing request
        yield ['event' => 'status', 'data' => ['step' => 'analyzing', 'message' => 'در حال تحلیل درخواست...']];

        // Progress: retrieving context if RAG is used
        if ($this->grounding['chunks'] > 0) {
            yield ['event' => 'status', 'data' => ['step' => 'context', 'chunks' => $this->grounding['chunks'], 'collection' => $this->grounding['collection'], 'message' => $this->grounding['chunks'] . ' قطعه یافت شد']];
        }

        // Progress: thinking/generating
        yield ['event' => 'status', 'data' => ['step' => 'thinking', 'message' => 'در حال تفکر...']];

        try {
            $response = $this->llmProvider->complete($enhancedMessages, $model, $temperature, $maxTokens);
        } catch (\Throwable $e) {
            yield ['event' => 'error', 'data' => ['message' => 'LLM request failed: ' . $e->getMessage()]];

            return;
        }

        $answer = $this->stripMonologue($response['choices'][0]['message']['content'] ?? $response['content'] ?? '');
        $stored = $this->history->recentMessages((int) $conversation->id);
        $messages = $this->history->merge($messages, $stored);

        yield ['event' => 'status', 'data' => ['step' => 'finalizing', 'message' => 'در حال نگارش پاسخ...']];
        yield ['event' => 'assistant_message', 'data' => [
            'content' => $answer,
            'sources' => $this->grounding,
        ]];
        yield ['event' => 'done', 'data' => ['message' => '[DONE]']];
    }
}
