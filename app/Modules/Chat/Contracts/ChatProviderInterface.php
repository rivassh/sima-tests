<?php

namespace App\Modules\Chat\Contracts;

/**
 * Interface for chat provider implementations.
 *
 * Defines the contract for communicating with LLM services,
 * enabling abstraction and easy swapping between different providers.
 */

interface ChatProviderInterface
{
    /**
     * Send a chat completion request.
     *
     * @param array $messages Array of message objects (each with role, content, name).
     * @param string $model Optional model name (defaults to configured default).
     * @param float $temperature Optional temperature (defaults to 0.7).
     * @param int|null $maxTokens Optional max tokens (defaults to null).
     * @return array Structured response from the LLM (matching OpenAI format).
     */
    public function complete(array $messages, string $model = '', float $temperature = 0.7, ?int $maxTokens = null): array;
}
