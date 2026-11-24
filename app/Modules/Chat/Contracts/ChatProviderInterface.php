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
     * Send a chat completion request with optional native tool-calling support.
     *
     * When $tools is provided, the LLM may return `tool_calls` in the response,
     * which must be executed and fed back to the LLM for a final answer.
     *
     * @param array $messages       Array of message objects (each with role, content, name, and optionally tool_calls).
     * @param string $model         Optional model name (defaults to configured default).
     * @param float $temperature    Optional temperature (defaults to 0.7).
     * @param int|null $maxTokens   Optional max tokens (defaults to null).
     * @param array|null $tools     Optional array of OpenAI-function-tool definitions.
     *                              Each tool: {type: 'function', function: {name, description, parameters}}.
     * @param string|null $responseFormat Optional response format ('json' or 'text'). Only used for non-streaming calls.
     * @return array Structured response from the LLM (matching OpenAI format).
     *            May contain tool_calls in the choices[0].message if the LLM requested a tool call.
     */
    public function complete(array $messages, string $model = '', float $temperature = 0.7, ?int $maxTokens = null, ?array $tools = null, ?string $responseFormat = null): array;

    /**
     * Send a chat completion request with native tool-calling support.
     *
     * Same contract as complete() but with the tools array always present
     * (useful when the caller guarantees tools should be forwarded).
     *
     * @param array $messages       Array of message objects.
     * @param array $tools          Array of OpenAI-function-tool definitions.
     * @param string $model         Optional model name.
     * @param float $temperature    Optional temperature.
     * @param int|null $maxTokens   Optional max tokens.
     * @param string|null $toolChoice  Optional tool_choice directive
     *                                  (e.g. 'auto', 'none', 'required', or
     *                                  {type:'function', function:{name:...}}).
     * @param string|null $responseFormat Optional response format ('json' or 'text'). Only used for non-streaming calls.
     * @return array Structured response from the LLM.
     */
    public function completeWithTools(array $messages, array $tools, string $model = '', float $temperature = 0.7, ?int $maxTokens = null, ?string $toolChoice = null, ?string $responseFormat = null): array;
}
