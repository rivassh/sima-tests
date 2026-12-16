<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\Contracts\MessageInterface;
use App\Services\AI\Contracts\ResponseInterface;

/**
 * Interface for LLM Client implementations.
 *
 * This interface defines the contract for communicating with LLM services,
 * enabling abstraction and easy swapping between different providers (OpenRouter,
 * OpenAI, Anthropic, etc.) via the modular-mimo-adapter gateway.
 *
 * @package App\Services\AI\Contracts
 */
interface LLMClientInterface
{
    /**
     * Send a non-streaming chat completion request.
     *
     * @param array<mixed, ChatMessageInterface> $messages
     * @param string $model Optional model name (defaults to configured default)
     * @param float $temperature Optional temperature (0.0 - 1.0)
     * @param ?int $maxTokens Optional maximum tokens to generate
     *
     * @return ResponseInterface The structured response from the LLM
     *
     * @throws \Exception If the request fails after all retry attempts
     */
    public function chatNonStreaming(
        array $messages,
        string $model = '',
        float $temperature = 0.7,
        ?int $maxTokens = null
    ): ResponseInterface;

    /**
     * Send a streaming chat completion request (SSE).
     *
     * @param array<mixed, ChatMessageInterface> $messages
     * @param string $model Optional model name (defaults to configured default)
     * @param float $temperature Optional temperature (0.0 - 1.0)
     * @param ?int $maxTokens Optional maximum tokens to generate
     *
     * @return \Generator<string, ResponseInterface> Yields response chunks
     *
     * @throws \Exception If the request fails
     */
    public function chatStreaming(
        array $messages,
        string $model = '',
        float $temperature = 0.7,
        ?int $maxTokens = null
    ): \Generator;
}

/**
 * Interface for a chat message entity.
 *
 * Normalizes message representation across different LLM providers,
 * handling role, content, and optional name fields consistently.
 *
 * @package App\Services\AI\Contracts
 */
interface MessageInterface
{
    /**
     * Get the role of the message sender.
     *
     * @return string The role (system, user, assistant)
     */
    public function getRole(): string;

    /**
     * Get the content of the message.
     *
     * @return string The message content
     */
    public function getContent(): string;

    /**
     * Get the optional name/author of the message.
     *
     * @return string|null The name, or null if not set
     */
    public function getName(): ?string;
}

/**
 * Interface for LLM response entities.
 *
 * Standardizes the response format across different providers,
 * ensuring consistent access to content, role, and metadata.
 *
 * @package App\Services\AI\Contracts
 */
interface ResponseInterface
{
    /**
     * Get the role of the response message.
     *
     * @return string The role (assistant, system, user)
     */
    public function getRole(): string;

    /**
     * Get the content of the response.
     *
     * @return string The response content (may be empty for tool calls, etc.)
     */
    public function getContent(): string;

    /**
     * Get the model name that generated the response.
     *
     * @return string The model identifier
     */
    public function getModel(): string;

    /**
     * Get the raw response data.
     *
     * @return mixed The underlying response data (array, object, etc.)
     */
    public function getRaw(): mixed;

    /**
     * Check if the response was successful.
     *
     * @return bool True if the request completed successfully
     */
    public function isSuccessful(): bool;
}