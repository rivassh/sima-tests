<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Modules\Chat\Services\ChatQueryService;
use App\Services\AI\Contracts\LLMClientInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Legacy AI chat endpoints (backward-compatible surface for the ســـیــمـا chatbot).
 *
 * The canonical, tested API lives in the Chat module at
 * /api/v1/chat/completions and /api/v1/chat/query. These controllers mirror
 * that contract under the older /api/ai/* family so callers can switch without
 * changing their URL shape.
 */
class ChatController extends Controller
{
    protected LLMClientInterface $llmClient;
    protected ChatQueryService $chatService;

    public function __construct(LLMClientInterface $llmClient, ChatQueryService $chatService)
    {
        $this->llmClient = $llmClient;
        $this->chatService = $chatService;
    }

    public function chat(Request $request): JsonResponse
    {
        $validated = $this->validateChatRequest($request);

        return $this->chatService->complete(
            messages: $validated['messages'],
            model: $validated['model'],
            temperature: $validated['temperature'] ?? 0.7,
            maxTokens: $validated['max_tokens'] ?? null,
        );
    }

    public function stream(Request $request): \Illuminate\Http\StreamResponse
    {
        $validated = $this->validateChatRequest($request);

        $model = $validated['model'];
        $temperature = $validated['temperature'] ?? 0.7;
        $messages = $validated['messages'];

        return response()->stream(function () use ($messages, $model, $temperature) {
            echo $this->formatSSE('data: {"type":"start","model":"' . $model . '"}\n\n');
            ob_flush();
            flush();

            try {
                foreach ($this->llmClient->chatStreaming($messages, $model, $temperature) as $chunk) {
                    $content = $chunk->getContent();
                    if ($content !== '') {
                        echo $this->formatSSE(json_encode([
                            'type' => 'content',
                            'content' => $content,
                            'model' => $chunk->getModel(),
                        ], JSON_UNESCAPED_UNICODE) . "\n\n");
                    }
                    ob_flush();
                    flush();
                }

                echo $this->formatSSE('data: {"type":"complete","model":"' . $model . '"}\n\n');
            } catch (Throwable $e) {
                echo $this->formatSSE(json_encode([
                    'type' => 'error',
                    'message' => $e->getMessage(),
                ], JSON_UNESCAPED_UNICODE) . "\n\n");
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    protected function validateChatRequest(Request $request): array
    {
        return $request->validate([
            'model' => 'required|string',
            'messages' => 'required|array',
            'messages.*.role' => 'required|in:system,user,assistant',
            'messages.*.content' => 'required|string',
            'temperature' => 'sometimes|numeric|between:0,2',
            'max_tokens' => 'sometimes|integer|min:1',
        ]);
    }

    protected function formatSSE(string $event): string
    {
        return $event;
    }
}
