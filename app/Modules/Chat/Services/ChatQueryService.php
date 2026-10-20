<?php

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Contracts\RagRetrieverInterface;
use App\Modules\Chat\Services\IntentParser;
use App\Modules\Chat\Services\PromptBuilder;
use Illuminate\Http\JsonResponse;

/**
 * Orchestrates chat queries: intent parsing, RAG retrieval, system prompt
 * building, LLM call, and response formatting.
 *
 * Mirrors cchat's ChatQueryService::query() flow:
 *   parseIntent() -> deterministic match / LLM path
 *   LlmService::complete() -> OpenWebUIProvider::complete()
 */

class ChatQueryService
{
    protected ChatProviderInterface $llmProvider;
    protected IntentParser $intentParser;
    protected PromptBuilder $promptBuilder;
    protected RagRetrieverInterface $retriever;

    public function __construct(
        ChatProviderInterface $llmProvider,
        IntentParser $intentParser,
        PromptBuilder $promptBuilder,
        RagRetrieverInterface $retriever
    ) {
        $this->llmProvider = $llmProvider;
        $this->intentParser = $intentParser;
        $this->promptBuilder = $promptBuilder;
        $this->retriever = $retriever;
    }

    /**
     * Handle a chat completion request without explicit RAG context
     * (the "1st prompt" shape: plain chat-completions body).
     */
    public function complete(array $messages, string $model, float $temperature, ?int $maxTokens): JsonResponse
    {
        // Parse intent for metrics/routing (does not alter flow for chat-only queries).
        $intent = $this->intentParser->classify($messages);

        $response = $this->llmProvider->complete($messages, $model, $temperature, $maxTokens);

        return $this->formatResponse($response, $model);
    }

    /**
     * Handle a RAG-grounded chat query (the "2nd prompt" shape: collection_id + top_k).
     */
    public function completeWithCollection(array $messages, string $model, string $collectionName, int $topK, float $temperature = 0.3, ?int $maxTokens = null): JsonResponse
    {
        $intent = $this->intentParser->classify($messages);

        $lastUserMessage = $this->getLastUserMessage($messages);
        if (!$lastUserMessage) {
            return $this->complete($messages, $model, $temperature, $maxTokens);
        }

        $query = $lastUserMessage['content'] ?? '';

        // Two-step retrieval: fetch chunks, then validate confidence
        $chunks = $this->promptBuilder->retrieveContext($collectionName, $query, $topK);
        $hasValidContext = $this->promptBuilder->validateContextConfidence($chunks);
        $ragContext = '';

        if ($hasValidContext) {
            $ragContext = $this->promptBuilder->formatContext($chunks);
        }

        // Inject context into messages
        $enhancedMessages = $this->promptBuilder->injectContext($messages, $ragContext);

        // Call LLM provider
        $response = $this->llmProvider->complete($enhancedMessages, $model, $temperature, $maxTokens);

        return $this->formatResponse($response, $model);
    }

    protected function formatResponse(array $response, string $model): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $response['id'] ?? uniqid(),
                'object' => 'chat.completion',
                'created' => $response['created'] ?? time(),
                'model' => $response['model'] ?? $model,
                'choices' => [
                    [
                        'index' => 0,
                        'message' => [
                            'role' => 'assistant',
                            'content' => $response['choices'][0]['message']['content'] ?? $response['content'] ?? '',
                        ],
                        'finish_reason' => $response['choices'][0]['finish_reason'] ?? 'stop',
                    ],
                ],
            ],
        ]);
    }

    protected function getLastUserMessage(array $messages): ?array
    {
        $userMessages = array_filter($messages, fn($m) => ($m['role'] ?? '') === 'user');
        if (empty($userMessages)) {
            return null;
        }
        return end($userMessages);
    }
}