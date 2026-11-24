<?php

namespace App\Services\AI\Streaming;

use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\AI\DTO\StreamChunk;
use App\Services\AI\Helpers\PersianNormalizer;
use App\Services\AI\Helpers\RTLHelper;

class SSEHandler
{
    protected LLMClientInterface $client;
    protected PersianNormalizer $normalizer;
    protected RTLHelper $rtlHelper;

    public function __construct(
        LLMClientInterface $client,
        PersianNormalizer $normalizer = null,
        RTLHelper $rtlHelper = null
    ) {
        $this->client = $client;
        $this->normalizer = $normalizer ?? new PersianNormalizer();
        $this->rtlHelper = $rtlHelper ?? new RTLHelper();
    }

    public function streamChat(array $messages, string $model = 'youse', float $temperature = 0.7): \Generator
    {
        yield $this->formatSSE('data: {"type":"start","model":"' . $model . '"}' . "\n\n");

        try {
            $request = new \App\Services\AI\DTO\ChatCompletionRequest(
                model: $model,
                messages: $messages,
                temperature: $temperature,
                stream: true
            );

            foreach ($this->client->stream($request) as $chunk) {
                foreach ($chunk->choices as $choice) {
                    $delta = $choice['delta'] ?? $choice['message'] ?? [];
                    $content = $delta['content'] ?? '';

                    if ($content !== '') {
                        $normalizedContent = $this->normalizer->cleanText($content);
                        $rtlContent = $this->rtlHelper->wrapRTL($normalizedContent);

                        yield $this->formatSSE(json_encode([
                            'type' => 'content',
                            'content' => $rtlContent,
                            'content_normalized' => $normalizedContent,
                            'model' => $chunk->model,
                            'created' => $chunk->created
                        ], JSON_UNESCAPED_UNICODE) . "\n\n");
                    }
                }
            }

            yield $this->formatSSE('data: {"type":"complete","model":"' . $model . '"}' . "\n\n");
        } catch (\Throwable $e) {
            yield $this->formatSSE(json_encode([
                'type' => 'error',
                'message' => $e->getMessage(),
                'code' => $e->getCode()
            ], JSON_UNESCAPED_UNICODE) . "\n\n");
        }
    }

    public function streamNonBlocking(array $messages, string $model = 'youse', float $temperature = 0.7): array
    {
        $events = [];
        foreach ($this->streamChat($messages, $model, $temperature) as $event) {
            $events[] = $event;
        }
        return $events;
    }

    protected function formatSSE(string $data): string
    {
        return $data;
    }
}