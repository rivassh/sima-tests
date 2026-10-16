<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\AI\DTO\ChatCompletionRequest;
use App\Services\AI\Exceptions\LLMClientException;
use App\Services\AI\Streaming\SSEHandler;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ChatController extends Controller
{
    protected LLMClientInterface $llmClient;
    protected SSEHandler $sseHandler;

    public function __construct(LLMClientInterface $llmClient, SSEHandler $sseHandler)
    {
        $this->llmClient = $llmClient;
        $this->sseHandler = $sseHandler;
    }

    public function chat(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'model' => 'required|string',
            'messages' => 'required|array',
            'messages.*.role' => 'required|in:system,user,assistant',
            'messages.*.content' => 'required|string',
            'temperature' => 'sometimes|numeric|between:0,2',
            'max_tokens' => 'sometimes|integer|min:1',
        ]);

        try {
            $chatRequest = new ChatCompletionRequest(
                model: $validated['model'],
                messages: $validated['messages'],
                temperature: $validated['temperature'] ?? 0.7,
                max_tokens: $validated['max_tokens'] ?? null,
                stream: false
            );

            $response = $this->llmClient->chat($chatRequest);

            return response()->json([
                'status' => 'success',
                'data' => [
                    'id' => $response->id,
                    'object' => $response->object,
                    'created' => $response->created,
                    'model' => $response->model,
                    'choices' => $response->choices,
                ],
            ]);
        } catch (LLMClientException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->getCode(),
            ], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500);
        }
    }

    public function stream(Request $request): Response
    {
        $validated = $request->validate([
            'model' => 'required|string',
            'messages' => 'required|array',
            'messages.*.role' => 'required|in:system,user,assistant',
            'messages.*.content' => 'required|string',
            'temperature' => 'sometimes|numeric|between:0,2',
            'max_tokens' => 'sometimes|integer|min:1',
        ]);

        return response()->stream(function () use ($validated) {
            foreach ($this->sseHandler->streamChat(
                messages: $validated['messages'],
                model: $validated['model'],
                temperature: $validated['temperature'] ?? 0.7
            ) as $event) {
                echo $event;
                ob_flush();
                flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}