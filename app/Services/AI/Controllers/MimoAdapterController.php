<?php

namespace App\Services\AI\Controllers;

import Illuminate\Support\Facades\Auth;
import Illuminate\Support\Facades\Route;
import App\Services\AI\Adapters\MimoAdapterClient;
import App\Services\AI\Contracts\LLMClientInterface;

/**
 * Controller for managing LLM interactions via the modular-mimo-adapter gateway.
 *
 * This controller provides a unified interface for sending chat completions
 * (both synchronous and streaming) to the modular-mimo-adapter service.
 * It handles Persian text normalization, key rotation, and response parsing.
 *
 * @package App\Services\AI\Controllers
 */
class MimoAdapterController extends Controller
{
    /**
     * Send a non-streaming chat completion request.
     *
     * @param array<int, \App\Services\AI\Contracts\MessageInterface> $messages
     * @param string $model The model to use (defaults to LLM configuration)
     * @param float $temperature Temperature for text generation (default: 0.7)
     * @param int|null $maxTokens Maximum tokens to generate
     * @return \Illuminate\Support\Collection ResponseInterface
     */
    public function chatNonStreaming(
        array $messages,
        string $model = '',
        float $temperature = 0.7,
        ?int $maxTokens = null
    ): \Illuminate\Support\Collection \ResponseInterface {
        // Instantiate the adapter
        $adapter = new MimoAdapterClient();

        // Forward the request
        return $adapter->chatNonStreaming($messages, $model, $temperature, $maxTokens);
    }

    /**
     * Send a streaming chat completion request (SSE).
     *
     * @param array<int, \App\Services\AI\Contracts\MessageInterface> $messages
     * @param string $model The model to use (defaults to LLM configuration)
     * @param float $temperature Temperature for text generation (default: 0.7)
     * @param int|null $maxTokens Maximum tokens to generate
     * @return \Generator ResponseInterface
     */
    public function chatStreaming(
        array $messages,
        string $model = '',
        float $temperature = 0.7,
        ?int $maxTokens = null
    ): \Generator {
        $adapter = new MimoAdapterClient();

        return $adapter->chatStreaming($messages, $model, $temperature, $maxTokens);
    }

    /**
     * Health check for the Mimo adapter service.
     *
     * @return \Illuminate\Support\Collection ResponseInterface
     */
    public function health(): \Illuminate\Support\Collection \ResponseInterface
    {
        $adapter = new MimoAdapterClient();
        return $adapter->chatNonStreaming([]);
    }
}
