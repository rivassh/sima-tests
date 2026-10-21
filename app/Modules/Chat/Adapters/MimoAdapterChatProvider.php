<?php

namespace App\Modules\Chat\Adapters;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use Exception;
use Illuminate\Support\Facades\Http;

/**
 * Chat provider that communicates with the modular-mimo-adapter service.
 *
 * This provider mirrors the existing MimoAdapterClient but provides a clean
 * contract for OpenAI-style chat completions.
 */

class MimoAdapterChatProvider implements ChatProviderInterface
{
    protected string $baseUrl;
    protected string $apiKey;

    public function __construct(string $baseUrl = 'http://localhost:8000', string $apiKey = '')
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
    }

    public function complete(array $messages, string $model = '', float $temperature = 0.7, ?int $maxTokens = null, ?array $tools = null): array
    {
        if (empty($tools)) {
            $model = $model ?: config('llm.default_model', 'youse');

            $payload = [
                'model' => $model,
                'messages' => $messages,
                'stream' => false,
                'temperature' => $temperature,
            ];

            if ($maxTokens) {
                $payload['max_tokens'] = $maxTokens;
            }

            $response = Http::timeout((int) config('llm.timeout', 120))
                ->connectTimeout(10)
                ->withHeaders([
                    'Authorization' => "Bearer {$this->apiKey}",
                    'Content-Type' => 'application/json',
                ])->post("{$this->baseUrl}/chat/completions", $payload);

            if ($response->failed()) {
                throw new Exception(
                    "Chat request failed: {$response->status()} - " . ($response->json()['message'] ?? $response->body())
                );
            }

            return $response->json();
        }

        return $this->completeWithTools($messages, $tools, $model, $temperature, $maxTokens);
    }

    public function completeWithTools(array $messages, array $tools, string $model = '', float $temperature = 0.7, ?int $maxTokens = null, ?string $toolChoice = null): array
    {
        $model = $model ?: config('llm.default_model', 'youse');

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'tools' => $tools,
            'stream' => false,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ];

        if ($toolChoice !== null) {
            $payload['tool_choice'] = $toolChoice;
        }

        $response = Http::timeout((int) config('llm.timeout', 120))
            ->connectTimeout(10)
            ->withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'Content-Type' => 'application/json',
            ])->post("{$this->baseUrl}/chat/completions", $payload);

        if ($response->failed()) {
            throw new Exception(
                "Chat request failed: {$response->status()} - " . ($response->json()['message'] ?? $response->body())
            );
        }

        $data = $response->json();

        // Pass through tool_calls / finish_reason / role from upstream
        // so the caller can detect a tool-request and handle it downstream.
        if (isset($data['choices'][0]['message']['tool_calls'])) {
            $data['tool_calls'] = $data['choices'][0]['message']['tool_calls'];
        }
        if (isset($data['choices'][0]['finish_reason'])) {
            $data['finish_reason'] = $data['choices'][0]['finish_reason'];
        }
        if (isset($data['choices'][0]['message']['role'])) {
            $data['role'] = $data['choices'][0]['message']['role'];
        }

        return $data;
    }
}