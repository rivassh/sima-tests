<?php

namespace App\Modules\Chat\Adapters;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Tools\InfrastructureException;
use App\Modules\Chat\Tools\ProviderRequestException;
use Illuminate\Support\Facades\Http;

/**
 * Local Ollama chat provider.
 *
 * Used ONLY as an infrastructure fallback when the primary provider
 * (MimoAdapterChatProvider) is unreachable: HTTP 5xx, connection failure,
 * network timeout, or transport failure. It is never used for schema
 * validation failures, malformed tool calls, unknown tools, authorization
 * failures, or application/domain exceptions.
 *
 * URLs and credentials are never hardcoded: they come from config() and
 * the services config, which read from environment variables.
 */
class OllamaChatProvider implements ChatProviderInterface
{
    protected string $baseUrl;

    protected string $apiKey;

    protected string $model;

    protected int $timeout;

    protected int $connectTimeout;

    public function __construct(
        ?string $baseUrl = null,
        ?string $apiKey = null,
        ?string $model = null,
        ?int $timeout = null,
        ?int $connectTimeout = null
    ) {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('chat.fallback.ollama.base_url', 'http://localhost:11434'), '/');
        $this->apiKey = $apiKey ?? (string) config('chat.fallback.ollama.api_key', '');
        $this->model = $model ?? (string) config('chat.fallback.ollama.model', 'llama3.1:8b');
        $this->timeout = $timeout ?? (int) config('chat.fallback.ollama.timeout', 120);
        $this->connectTimeout = $connectTimeout ?? (int) config('chat.fallback.ollama.connect_timeout', 10);
    }

    public function complete(array $messages, string $model = '', float $temperature = 0.7, ?int $maxTokens = null, ?array $tools = null, ?string $responseFormat = null): array
    {
        if (empty($tools)) {
            return $this->postChatCompletions([
                'model' => $model ?: $this->model,
                'messages' => $messages,
                'stream' => false,
                'temperature' => $temperature,
            ], $maxTokens, $responseFormat);
        }

        return $this->completeWithTools($messages, $tools, $model, $temperature, $maxTokens, null, $responseFormat);
    }

    public function completeWithTools(array $messages, array $tools, string $model = '', float $temperature = 0.7, ?int $maxTokens = null, ?string $toolChoice = null, ?string $responseFormat = null): array
    {
        $payload = [
            'model' => $model ?: $this->model,
            'messages' => $messages,
            'tools' => $tools,
            'stream' => false,
            'temperature' => $temperature,
        ];

        if ($maxTokens) {
            $payload['max_tokens'] = $maxTokens;
        }
        if ($toolChoice !== null) {
            $payload['tool_choice'] = $toolChoice;
        }

        return $this->postChatCompletions($payload, $maxTokens, $responseFormat);
    }

    protected function postChatCompletions(array $payload, ?int $maxTokens = null, ?string $responseFormat = null): array
    {
        if ($responseFormat !== null) {
            $payload['format'] = $this->mapResponseFormat($responseFormat);
        }

        $request = Http::timeout($this->timeout)
            ->connectTimeout($this->connectTimeout)
            ->withHeaders([
                'Content-Type' => 'application/json',
            ]);

        if ($this->apiKey !== '') {
            $request = $request->withHeaders(['Authorization' => "Bearer {$this->apiKey}"]);
        }

        try {
            $response = $request->post("{$this->baseUrl}/api/chat", $payload);
        } catch (\Throwable $e) {
            throw new InfrastructureException('Ollama upstream request failed: '.$e->getMessage(), $e);
        }

        // Graceful fallback: if response_format not supported, retry without it
        if ($responseFormat !== null && $response->failed()) {
            $status = $response->status();
            $body = $response->json();
            $errorMsg = is_array($body) ? ($body['error'] ?? $body['message'] ?? '') : '';

            if ($status === 400 && stripos($errorMsg, 'format') !== false) {
                // Server doesn't support 'format' parameter; retry without it
                unset($payload['format']);
                try {
                    $response = $request->post("{$this->baseUrl}/api/chat", $payload);
                } catch (\Throwable $e) {
                    throw new InfrastructureException('Ollama upstream request failed (retry): '.$e->getMessage(), $e);
                }

                if ($response->failed()) {
                    $status = $response->status();
                    if ($status >= 500) {
                        throw new InfrastructureException($this->formatHttpError($response));
                    }
                    throw new ProviderRequestException($this->formatHttpError($response));
                }
            }
        }

        if ($response->failed()) {
            $status = $response->status();

            if ($status >= 500) {
                throw new InfrastructureException($this->formatHttpError($response));
            }

            throw new ProviderRequestException($this->formatHttpError($response));
        }

        $data = $response->json();

        // Normalize Ollama's shape to the OpenAI shape the orchestrator expects.
        if (isset($data['message']) && ! isset($data['choices'])) {
            $data = [
                'id' => $data['id'] ?? uniqid(),
                'object' => 'chat.completion',
                'created' => $data['created_at'] ?? time(),
                'model' => $data['model'] ?? $this->model,
                'choices' => [[
                    'index' => 0,
                    'message' => $data['message'],
                    'finish_reason' => $data['done'] ?? true ? 'stop' : 'length',
                ]],
            ];
        }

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

    /**
     * Map simple response format keys to Ollama API format.
     *
     * @param string $format 'json' or 'text'
     * @return string
     */
    protected function mapResponseFormat(string $format): string
    {
        return match ($format) {
            'json' => 'json',
            'text' => '',
            default => '',
        };
    }

    protected function formatHttpError($response): string
    {
        $status = $response->status();
        $body = '';
        try {
            $json = $response->json();
            if (is_array($json)) {
                $body = (string) ($json['error'] ?? $json['message'] ?? '');
            }
        } catch (\Throwable $e) {
            $body = '';
        }
        if ($body === '') {
            $body = mb_substr((string) $response->body(), 0, 300);
        }

        return trim("Ollama request failed: {$status} - {$body}");
    }
}
