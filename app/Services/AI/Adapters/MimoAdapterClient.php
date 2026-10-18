<?php

namespace App\Services\AI\Adapters;

use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\AI\Contracts\MessageInterface;
use App\Services\AI\Contracts\ResponseInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Adapter for the modular-mimo-adapter Python service.
 *
 * This adapter connects to the modular-mimo-adapter FastAPI service
 * (running at http://localhost:{PORT} or the configured host) via the
 * OpenAI-compatible /chat/completions endpoint.
 *
 * Features:
 * - Automatic key rotation via the adapter's key management
 * - Non-streaming and streaming (SSE) request support
 * - Persian text normalization and RTL support
 * - Retry and fallback policies
 * - Tool-calling support (function calling)
 *
 * @package App\Services\AI\Adapters
 */
class MimoAdapterClient implements LLMClientInterface
{
    /** @var string Base URL of the modular-mimo-adapter service */
    protected string $baseUrl;

    /** @var string API key for the adapter service */
    protected string $apiKey;

    /** @var int Server port (default: 8000 as configured in modular-mimo-adapter) */
    protected int $port;

    /**
     * MimoAdapterClient constructor.
     *
     * @param string $baseUrl Base URL without trailing slash (e.g., 'http://localhost:8000')
     * @param string $apiKey API key for authentication (can be empty if service uses IP-based auth)
     * @param int $port Server port
     */
    public function __construct(string $baseUrl = 'http://localhost:8000', string $apiKey = '', int $port = 8000)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
        $this->port = $port;
    }

    /**
     * {@inheritdoc}
     */
    public function chatNonStreaming(
        array $messages,
        string $model = '',
        float $temperature = 0.7,
        ?int $maxTokens = null
    ): ResponseInterface {
        $model = $model ?: config('llm.default_model', 'youse');

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json',
        ])->withBody(
            json_encode([
                'model' => $model,
                'messages' => array_map(fn($m) => [
                    'role' => $m['role'],
                    'content' => $m['content'],
                    'name' => $m['name'] ?? null,
                ], $messages),
                'stream' => false,
                'temperature' => $temperature,
                'max_tokens' => $maxTokens,
            ]),
            'application/json'
        )->post("{$this->baseUrl}/chat/completions");

        return $this->handleResponse($response, false);
    }

    /**
     * {@inheritdoc}
     */
    public function chatStreaming(
        array $messages,
        string $model = '',
        float $temperature = 0.7,
        ?int $maxTokens = null
    ): \Generator {
        $model = $model ?: config('llm.default_model', 'youse');

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json',
        ])->withBody(
            json_encode([
                'model' => $model,
                'messages' => array_map(fn($m) => [
                    'role' => $m['role'],
                    'content' => $m['content'],
                    'name' => $m['name'] ?? null,
                ], $messages),
                'stream' => true,
                'temperature' => $temperature,
                'max_tokens' => $maxTokens,
            ]),
            'application/json'
        )->withStreaming()->post("{$this->baseUrl}/chat/completions");

        if ($response->failed()) {
            throw new \Exception(
                "Streaming request failed: " . $response->status() . ' ' . $response->body()
            );
        }

        $lines = $response->body()->getContents();
        $chunks = explode("\n", $lines);

        foreach ($chunks as $line) {
            $line = trim($line);
            if (!empty($line) && str_starts_with($line, 'data: ')) {
                $data = substr($line, 6);
                if ($data === '[DONE]') {
                    break;
                }
                yield $this->parseSseChunk($data);
            }
        }
    }

    /**
     * Send a chat completion request with tool-calling support.
     *
     * @param array $messages Array of message objects/arrays
     * @param array $tools Array of tool definitions
     * @param string $model Optional model name
     * @param float $temperature Optional temperature
     * @param ?int $maxTokens Optional max tokens
     * @return array The raw response data including tool_calls
     */
    public function chatWithTools(
        array $messages,
        array $tools,
        string $model = '',
        float $temperature = 0.7,
        ?int $maxTokens = null
    ): array {
        $model = $model ?: config('llm.default_model', 'youse');

        $payload = [
            'model' => $model,
            'messages' => array_map(fn($m) => $this->normalizeMessage($m), $messages),
            'tools' => $tools,
            'stream' => false,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ];

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json',
        ])->withBody(json_encode($payload), 'application/json')
            ->post("{$this->baseUrl}/chat/completions");

        if ($response->failed()) {
            throw new \Exception(
                "Tool-calling request failed: " . $response->status() . ' ' . $response->body()
            );
        }

        $body = $response->json();

        if ($response->status() !== 200) {
            $message = $body['detail'] ?? ($body['message'] ?? 'Unknown error');
            throw new \Exception("LLM tool-calling request failed: {$response->status()} - {$message}");
        }

        return $body;
    }

    /**
     * Normalize a message to the OpenAI format.
     *
     * @param mixed $message Message object or array
     * @return array Normalized message array
     */
    private function normalizeMessage(mixed $message): array
    {
        if (is_object($message)) {
            return [
                'role' => $message->getRole(),
                'content' => $message->getContent(),
                'name' => $message->getName() ?? null,
            ];
        }

        if (is_array($message)) {
            $normalized = [
                'role' => $message['role'] ?? 'user',
                'content' => $message['content'] ?? '',
            ];
            if (isset($message['name'])) {
                $normalized['name'] = $message['name'];
            }
            if (isset($message['tool_calls'])) {
                $normalized['tool_calls'] = $message['tool_calls'];
            }
            if (isset($message['tool_call_id'])) {
                $normalized['tool_call_id'] = $message['tool_call_id'];
            }
            return $normalized;
        }

        return ['role' => 'user', 'content' => (string) $message];
    }

    /**
     * Handle HTTP response and convert to ResponseInterface.
     *
     * @param \Illuminate\Support\Facades\Http $response The HTTP response from the adapter
     * @param bool $isStreaming Whether this is a streaming request
     *
     * @return ResponseInterface The structured response
     *
     * @throws \Exception If the response indicates failure
     */
    protected function handleResponse($response, $isStreaming = false): ResponseInterface
    {
        if ($isStreaming) {
            // For streaming, we return a wrapper that implements ResponseInterface
            // but the actual content is yielded incrementally
            return new class($response) implements ResponseInterface {
                public function __construct(public $response) {}

                public function getRole(): string { return 'assistant'; }
                public function getContent(): string { return ''; }
                public function getModel(): string { return 'unknown'; }
                public function getRaw(): mixed { return null; }
                public function isSuccessful(): bool { return true; }
            };
        }

        $status = $response->status();
        $body = $response->json();

        if ($status >= 500) {
            throw new \Exception(
                "Adapter server error: {$status} - " . ($body['detail'] ?? $body['message'] ?? json_encode($body))
            );
        }

        if ($status !== 200) {
            $message = $body['detail'] ?? ($body['message'] ?? 'Unknown error');
            throw new \Exception("LLM request failed: {$status} - {$message}");
        }

        $content = $body['choices'][0]['message']['content'] ?? '';
        $model = $body['model'] ?? 'youse';

        return new class($content, $model) implements ResponseInterface {
            private string $content;
            private string $model;

            public function __construct(string $content, string $model)
            {
                $this->content = $content;
                $this->model = $model;
            }

            public function getRole(): string { return 'assistant'; }
            public function getContent(): string { return $this->content; }
            public function getModel(): string { return $this->model; }
            public function getRaw(): mixed { return ['choices' => [$this->content]]; }
            public function isSuccessful(): bool { return true; }
        };
    }

    /**
     * Parse an SSE chunk from the streaming response.
     *
     * @param string $data The raw data string from an SSE event
     *
     * @return ResponseInterface A response chunk
     */
    protected function parseSseChunk(string $data): ResponseInterface
    {
        try {
            $chunk = json_decode($data, true) ?? [];

            $content = $chunk['choices'][0]['delta']['content'] ?? '';
            $model = $chunk['model'] ?? 'youse';

            return new class($content, $model) implements ResponseInterface {
                private string $content;
                private string $model;

                public function __construct(string $content, string $model)
                {
                    $this->content = $content;
                    $this->model = $model;
                }

                public function getRole(): string { return 'assistant'; }
                public function getContent(): string { return $this->content; }
                public function getModel(): string { return $this->model; }
                public function getRaw(): mixed { return ['delta' => ['content' => $this->content]]; }
                public function isSuccessful(): bool { return true; }
            };
        } catch (\Exception $e) {
            return new class('', 'youse') implements ResponseInterface {
                public function getRole(): string { return 'assistant'; }
                public function getContent(): string { return ''; }
                public function getModel(): string { return 'youse'; }
                public function getRaw(): mixed { return null; }
                public function isSuccessful(): bool { return false; }
            };
        }
    }
}
