<?php

namespace App\Services\AI\Clients;

use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\AI\DTO\ChatCompletionRequest;
use App\Services\AI\DTO\ChatCompletionResponse;
use App\Services\AI\DTO\StreamChunk;
use App\Services\AI\Exceptions\LLMClientException;
use App\Services\AI\Retry\RetryPolicy;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Generator;

class ModularMimoAdapter implements LLMClientInterface
{
    protected array $modelAliases = [];

    public function __construct(
        protected string $baseUrl = 'http://modular-mimo-adapter:8000',
        protected ?RetryPolicy $retryPolicy = null,
        protected int $requestTimeout = 120
    ) {
        $this->retryPolicy = $retryPolicy ?? new RetryPolicy();
        $this->modelAliases = [
            'youse' => config('llm.model_aliases.youse'),
            'mimo' => config('llm.model_aliases.mimo'),
        ];
    }

    protected function mapModel(string $model): string
    {
        return $this->modelAliases[strtolower($model)] ?? $model;
    }

    protected function resolveUrl(string $path): string
    {
        return rtrim($this->baseUrl, '/') . $path;
    }

    protected function buildRequestBody(ChatCompletionRequest $request): array
    {
        return [
            'model' => $request->model,
            'messages' => $request->messages,
            'temperature' => $request->temperature,
            'max_tokens' => $request->max_tokens,
            'stream' => $request->stream,
        ];
    }

    public function chat(ChatCompletionRequest $request): ChatCompletionResponse
    {
        $url = $this->resolveUrl('/chat/completions');
        $body = $this->buildRequestBody($request);

        $attempt = 0;
        $lastError = null;

        while ($attempt <= $this->retryPolicy->maxRetries) {
            try {
                $response = Http::timeout($this->requestTimeout)
                    ->withJson($body)
                    ->post($url);

                if (in_array($response->status(), $this->retryPolicy->retryableStatusCodes)) {
                    throw new LLMClientException(
                        "Request failed with status {$response->status()}",
                        $response->status(),
                        $response->json()
                    );
                }

                if (!$response->successful()) {
                    throw new LLMClientException(
                        "Request failed: {$response->status()}",
                        $response->status(),
                        $response->json()
                    );
                }

                $data = $response->json();
                
                return new ChatCompletionResponse(
                    id: $data['id'] ?? 'chatcmpl-' . time(),
                    model: $data['model'] ?? $request->model,
                    choices: $data['choices'] ?? [],
                    created: $data['created'] ?? time(),
                    finish_reason: $data['choices'][0]['finish_reason'] ?? null
                );
            } catch (LLMClientException $e) {
                $lastError = $e;

                if (in_array($e->statusCode, $this->retryPolicy->blacklistableStatusCodes)) {
                    Log::warning("LLM request blacklisted due to status {$e->statusCode}");
                    throw $e;
                }

                if ($attempt < $this->retryPolicy->maxRetries) {
                    $delay = (int)($this->retryPolicy->baseDelayMs * pow($this->retryPolicy->backoffMultiplier, $attempt));
                    usleep($delay * 1000);
                    $attempt++;
                    continue;
                }

                throw $e;
            }
        }

        throw new LLMClientException('Max retries exceeded');
    }

    public function stream(ChatCompletionRequest $request): Generator|iterable
    {
        $url = $this->resolveUrl('/chat/completions');
        $body = $this->buildRequestBody($request);
        $body['stream'] = true;

        $response = Http::timeout($this->requestTimeout)
            ->withJson($body)
            ->stream()
            ->get($url);

        if (!$response->successful()) {
            throw new LLMClientException(
                "Streaming request failed: {$response->status()}",
                $response->status(),
                $response->json()
            );
        }

        $buffer = '';
        $chunkId = 'chatcmpl-' . time();
        $created = time();

        foreach ($response->stream() as $line) {
            $buffer .= $line;

            while (true) {
                $pos = strpos($buffer, "\n\n");
                if ($pos === false) {
                    break;
                }

                $chunk = substr($buffer, 0, $pos + 2);
                $buffer = substr($buffer, $pos + 2);

                $chunk = trim($chunk);
                if (empty($chunk)) {
                    continue;
                }

                if (str_starts_with($chunk, 'data: ')) {
                    $json = substr($chunk, 6);
                    if ($json === '[DONE]') {
                        return;
                    }

                    $data = json_decode($json, true);
                    yield new StreamChunk(
                        id: $data['id'] ?? $chunkId,
                        model: $data['model'] ?? $request->model,
                        choices: $data['choices'] ?? [],
                        created: $data['created'] ?? $created
                    );
                }
            }
        }
    }

    public function healthCheck(): bool
    {
        try {
            $response = Http::timeout(5)->get($this->resolveUrl('/health'));
            return $response->successful() && $response->json('status') === 'healthy';
        } catch (\Exception $e) {
            Log::error('Health check failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    public function listModels(): array
    {
        try {
            $response = Http::timeout(5)->get($this->resolveUrl('/models'));
            if ($response->successful()) {
                return $response->json('models', []);
            }
            return [];
        } catch (\Exception $e) {
            Log::error('Failed to list models', ['error' => $e->getMessage()]);
            return [];
        }
    }

    public function getKeyUsage(): array
    {
        try {
            $response = Http::timeout(5)->get($this->resolveUrl('/key-usage'));
            return $response->json() ?? [];
        } catch (\Exception $e) {
            Log::error('Failed to get key usage', ['error' => $e->getMessage()]);
            return [];
        }
    }

    public function forceKeyRotation(): array
    {
        try {
            $response = Http::timeout(5)->post($this->resolveUrl('/key-rotation'));
            return $response->json();
        } catch (\Exception $e) {
            Log::error('Failed to rotate key', ['error' => $e->getMessage()]);
            return [];
        }
    }
}