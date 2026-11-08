<?php

namespace App\Services\AI\Streaming;

use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\AI\DTO\StreamChunk;
use App\Services\AI\Helpers\PersianNormalizer;
use App\Services\AI\Helpers\RTLHelper;

/**
 * Extended SSE handler for UI delta streaming.
 *
 * This handler streams JSON schema deltas for dynamic UI rendering,
 * extending the standard SSEHandler that streams text chunks.
 *
 * Format of each message:
 * {"type":"ui-delta","operation":"add|update|remove|replace","path":"/components/0/children/2","schema":{},"timestamp":"2024-01-01T00:00:00Z"}
 */
class SseUiHandler
{
    protected LLMClientInterface $client;
    protected PersianNormalizer $normalizer;
    protected RTLHelper $rtlHelper;
    protected string $eventType = 'ui-delta';

    public function __construct(
        LLMClientInterface $client,
        PersianNormalizer $normalizer = null,
        RTLHelper $rtlHelper = null
    ) {
        $this->client = $client;
        $this->normalizer = $normalizer ?? new PersianNormalizer();
        $this->rtlHelper = $rtlHelper ?? new RTLHelper();
    }

    /**
     * Stream UI deltas from LLM responses.
     *
     * @param array $messages Chat messages
     * @param string $model Model name
     * @param float $temperature Temperature
     * @return \Generator<string> SSE formatted UI delta events
     */
    public function streamUiDeltas(array $messages, string $model = 'youse', float $temperature = 0.7): \Generator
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
                        $uiSchema = $this->extractUiSchema($content);
                        if ($uiSchema !== null) {
                            $deltaMessage = [
                                'type' => 'ui-delta',
                                'operation' => 'add',
                                'path' => '/components/' . uniqid(),
                                'schema' => $uiSchema,
                                'timestamp' => (new \DateTimeImmutable())->format('c'),
                            ];

                            yield $this->formatSSE('data: ' . json_encode($deltaMessage, JSON_UNESCAPED_UNICODE) . "\n\n");
                        } else {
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

    /**
     * Extract UI schema from text content.
     *
     * @param string $content Text content from LLM
     * @return array|null UI schema or null if not found
     */
    private function extractUiSchema(string $content): ?array
    {
        $jsonStart = strpos($content, '{');
        $jsonEnd = strrpos($content, '}');

        if ($jsonStart !== false && $jsonEnd !== false && $jsonEnd > $jsonStart) {
            $jsonStr = substr($content, $jsonStart, $jsonEnd - $jsonStart + 1);
            $data = json_decode($jsonStr, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                if (isset($data['type']) && in_array($data['type'], ['container', 'card', 'grid', 'form'])) {
                    return $data;
                }
            }
        }

        if (preg_match('/```json\s*(\{.*?\})\s*```/s', $content, $matches)) {
            $data = json_decode($matches[1], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                if (isset($data['type']) && in_array($data['type'], ['container', 'card', 'grid', 'form'])) {
                    return $data;
                }
            }
        }

        return null;
    }

    protected function formatSSE(string $data): string
    {
        return $data;
    }
}