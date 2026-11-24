<?php

namespace App\Modules\Chat\Adapters;

use App\Modules\Chat\Contracts\ChatProviderInterface;
use App\Modules\Chat\Services\ProgressStatus;
use App\Modules\Chat\Tools\InfrastructureException;
use App\Modules\Chat\Tools\ProviderRequestException;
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
                $this->throwForFailedResponse($response);
            }

            return $this->dropReasoningFields($response->json());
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
            $this->throwForFailedResponse($response);
        }

        $data = $this->dropReasoningFields($response->json());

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

    /**
     * Map simple response format keys to OpenAI API format.
     *
     * @param string $format 'json' or 'text'
     * @return array
     */
    protected function mapResponseFormat(string $format): array
    {
        return match ($format) {
            'json' => ['type' => 'json_object'],
            'text' => ['type' => 'text'],
            default => ['type' => 'text'],
        };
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
            throw new InfrastructureException('Chat upstream request failed: ' . $e->getMessage(), $e);
        }
    }

    protected function throwForFailedResponse($response): never
    {
        $status = $response->status();

        // Only 5xx is an infrastructure failure eligible for fallback.
        // 4xx (auth, validation, rate limit, bad request) is a provider
        // request error and must propagate without fallback.
        if ($status >= 500) {
            throw new InfrastructureException($this->formatHttpError($response));
        }

        throw new ProviderRequestException($this->formatHttpError($response));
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

    /**
     * Strip any reasoning-like fields from a decoded upstream response before
     * returning it to the caller.
     *
     * Defense-in-depth: if the adapter ever starts emitting a separate
     * reasoning channel (reasoning_content / thought / delta.reasoning_content)
     * or embedding <think> tags in content, drop them here so they cannot
     * reach the chat service, SSE stream, or persisted messages.
     *
     * @param  mixed  $data  Decoded JSON payload (expected array).
     * @return mixed
     */
    protected function dropReasoningFields(mixed $data): mixed
    {
        if (! is_array($data)) {
            return $data;
        }

        $verbose = (bool) config('chat.debug.verbose', false);
        $forbidden = ProgressStatus::FORBIDDEN_FIELDS;
        $thinking = [];

        // Top-level reasoning fields.
        foreach ($forbidden as $field) {
            if (isset($data[$field])) {
                $thinking[$field] = $data[$field];
                if (! $verbose) {
                    unset($data[$field]);
                }
            }
        }

        // Per-message reasoning fields (non-streaming choices[0].message).
        if (isset($data['choices']) && is_array($data['choices'])) {
            foreach ($data['choices'] as $index => $choice) {
                if (! is_array($choice)) {
                    continue;
                }

                if (isset($choice['message']) && is_array($choice['message'])) {
                    foreach ($forbidden as $field) {
                        if (isset($data['choices'][$index]['message'][$field])) {
                            $thinking["choices.{$index}.message.{$field}"] = $data['choices'][$index]['message'][$field];
                            if (! $verbose) {
                                unset($data['choices'][$index]['message'][$field]);
                            } else {
                                $data['choices'][$index]['message']['thinking'] = $data['choices'][$index]['message'][$field];
                            }
                        }
                    }
                }

                // Streaming delta payloads: choices[0].delta.reasoning_content.
                if (isset($choice['delta']) && is_array($choice['delta'])) {
                    foreach ($forbidden as $field) {
                        if (isset($data['choices'][$index]['delta'][$field])) {
                            $thinking["choices.{$index}.delta.{$field}"] = $data['choices'][$index]['delta'][$field];
                            if (! $verbose) {
                                unset($data['choices'][$index]['delta'][$field]);
                            } else {
                                $data['choices'][$index]['delta']['thinking'] = $data['choices'][$index]['delta'][$field];
                            }
                        }
                    }
                }
            }
        }

        if ($verbose && $thinking !== []) {
            $data['thinking'] = $thinking;
        }

        // Strip embedded <think> blocks from message content so a model that
        // embeds CoT in `content` cannot leak it downstream. The chat
        // service's sanitizer also performs this, but defense-in-depth at
        // the provider boundary is preferred.
        $content = $data['choices'][0]['message']['content'] ?? $data['choices'][0]['delta']['content'] ?? null;
        if (is_string($content) && $content !== '') {
            $stripped = preg_replace('/<(think|analysis|internal)>.*?(?:<\/\1>|$)/isu', '', $content) ?? $content;
            $stripped = preg_replace('/\*\*think:\s*.*?\*\*/isu', '', $stripped) ?? $stripped;
            if ($stripped !== $content) {
                if ($verbose) {
                    $data['thinking']['content_blocks'] = $content;
                }
                if (isset($data['choices'][0]['message'])) {
                    $data['choices'][0]['message']['content'] = $stripped;
                }
                if (isset($data['choices'][0]['delta'])) {
                    $data['choices'][0]['delta']['content'] = $stripped;
                }
            }
        }

        return $data;
    }
}
