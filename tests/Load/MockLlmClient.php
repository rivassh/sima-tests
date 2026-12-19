<?php

declare(strict_types=1);

namespace Tests\Load;

use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\AI\Contracts\ResponseInterface;
use App\Services\AI\DTO\ChatCompletionRequest;
use App\Services\AI\DTO\StreamChunk;

/**
 * Deterministic, in-memory LLM client used to drive SSE load tests without
 * depending on the external mimo-adapter. Yields canned stream chunks so
 * SSE event throughput and latency can be measured locally.
 */
final class MockLlmClient implements LLMClientInterface
{
    public function chatNonStreaming(array $messages, string $model = '', float $temperature = 0.7, ?int $maxTokens = null): ResponseInterface
    {
        throw new \BadMethodCallException('chatNonStreaming is not exercised by SSE load tests');
    }

    public function chatStreaming(array $messages, string $model = '', float $temperature = 0.7, ?int $maxTokens = null): \Generator
    {
        throw new \BadMethodCallException('chatStreaming is not exercised by SSE load tests');
    }

    /**
     * Yield a fixed number of content chunks per request.
     */
    public function stream(ChatCompletionRequest $request): \Generator
    {
        for ($i = 0; $i < 5; $i++) {
            yield new StreamChunk(
                'chunk-' . $i,
                'youse',
                [['delta' => ['content' => 'load-test chunk ' . $i . ' '], 'index' => 0]],
            );
        }
    }
}
