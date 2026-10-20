<?php

namespace App\Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Chat\Services\ChatQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function __construct(ChatQueryService $chatService)
    {
        $this->chatService = $chatService;
    }

    /**
     * OpenAI-compatible chat completions endpoint.
     *
     * Accepts the 1st.prmpt.hlp payload shape:
     *   { model, messages, temperature, max_tokens }
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function completions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'model' => 'required|string',
            'messages' => 'required|array',
            'messages.*.role' => 'required|in:system,user,assistant',
            'messages.*.content' => 'required|string',
            'temperature' => 'sometimes|numeric|between:0,2',
            'max_tokens' => 'sometimes|integer|min:1',
        ]);

        return $this->chatService->complete(
            messages: $validated['messages'],
            model: $validated['model'] ?? 'youse',
            temperature: $validated['temperature'] ?? 0.7,
            maxTokens: $validated['max_tokens'] ?? null,
        );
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
        $validated = $request->validate([
            'model' => 'required|string',
            'messages' => 'required|array',
            'messages.*.role' => 'required|in:system,user,assistant',
            'messages.*.content' => 'required|string',
            'temperature' => 'sometimes|numeric|between:0,2',
            'max_tokens' => 'sometimes|integer|min:1',
            'collection_id' => 'required|string',
            'top_k' => 'required|integer|min:1',
        ]);

        return $this->chatService->completeWithCollection(
            messages: $validated['messages'],
            model: $validated['model'] ?? 'youse',
            collectionName: $validated['collection_id'],
            topK: $validated['top_k'],
            temperature: $validated['temperature'] ?? 0.3,
            maxTokens: $validated['max_tokens'] ?? null,
        );
    }
}