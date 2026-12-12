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

    public function complete(array $messages, string $model = '', float $temperature = 0.7, ?int $maxTokens = null, ?array $tools = null, ?string $responseFormat = null): array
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

            if ($responseFormat !== null) {
                $payload['response_format'] = $this->mapResponseFormat($responseFormat);
            }

            $response = $this->postChatCompletions($payload);

            if ($response->failed()) {
                throw new Exception($this->formatHttpError($response));
            }

            return $response->json();
        }

        return $this->completeWithTools($messages, $tools, $model, $temperature, $maxTokens, null, $responseFormat);
    }

    public function completeWithTools(array $messages, array $tools, string $model = '', float $temperature = 0.7, ?int $maxTokens = null, ?string $toolChoice = null, ?string $responseFormat = null): array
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

        if ($responseFormat !== null) {
            $payload['response_format'] = $this->mapResponseFormat($responseFormat);
        }

        $response = $this->postChatCompletions($payload);

        if ($response->failed()) {
            throw new Exception($this->formatHttpError($response));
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

    protected function postChatCompletions(array $payload)
    {
        $timeout = max(30, (int) config('llm.timeout', 120));
        $connectTimeout = max(5, (int) config('llm.connect_timeout', 10));

        $request = Http::timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->withHeaders([
                'Authorization' => "Bearer {$this->apiKey}",
                'Content-Type' => 'application/json',
            ]);

        $retries = max(0, (int) config('llm.max_retries', 0));
        if ($retries > 0) {
            $request = $request->retry($retries, 500, function ($exception, $request) {
                $response = method_exists($exception, 'response') ? $exception->response : null;
                $status = $response ? $response->status() : null;
                return $status === null || $status >= 500 || $status === 429;
            }, throw: false);
        }

        try {
            return $request->post("{$this->baseUrl}/chat/completions", $payload);
        } catch (\Throwable $e) {
            throw new Exception('Chat upstream request failed: ' . $e->getMessage(), 0, $e);
        }
    }

    protected function mapResponseFormat(string $format): array
    {
        return match ($format) {
            'json' => ['type' => 'json_object'],
            'text' => ['type' => 'text'],
            default => ['type' => 'text'],
        };
    }

    protected function formatHttpError($response): string
    {
        $status = $response->status();
        $body = '';
        try {
            $json = $response->json();
            if (is_array($json)) {
                $body = (string) ($json['message'] ?? $json['error']['message'] ?? $json['error'] ?? '');
            }
        } catch (\Throwable $e) {
            $body = '';
        }
        if ($body === '') {
            $body = mb_substr((string) $response->body(), 0, 300);
        }

        return trim("Chat request failed: {$status} - {$body}");
    }

}
