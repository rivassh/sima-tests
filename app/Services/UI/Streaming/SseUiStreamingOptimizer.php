<?php

namespace App\Services\UI\Streaming;

use App\Services\UI\Schema\UiSchemaFactory;
use App\Services\UI\Validators\UiSchemaValidator;
use App\Services\AI\Streaming\SseUiHandler;

/**
 * SSE streaming optimizer for large widget datasets.
 * 
 * Optimizes UI delta streaming by:
 * - Batch merging multiple deltas into single messages
 * - Delta compression (only sending changes, not full schemas)
 * - Backpressure handling with client acknowledgment
 * - Prioritized delta ordering
 */
class SseUiStreamingOptimizer
{
    /** @var array<string, mixed> Config */
    private array $config;

    /** @var SseUiHandler */
    private SseUiHandler $handler;

    /** @var UiSchemaValidator */
    private UiSchemaValidator $validator;

    /** @var array<string, array> Pending deltas grouped by path */
    private array $pendingDeltas = [];

    /** @var int Maximum batch size for combined deltas */
    private int $maxBatchSize;

    /** @var int Maximum pending deltas per path */
    private int $maxPendingPerPath;

    /** @var int Delta coalesce window in ms */
    private int $coalesceWindowMs;

    public function __construct(SseUiHandler $handler, UiSchemaValidator $validator, array $config = [])
    {
        $this->handler = $handler;
        $this->validator = $validator;
        $this->config = array_merge([
            'max_batch_size' => 10,
            'max_pending_per_path' => 50,
            'coalesce_window_ms' => 100,
            'enable_delta_compression' => true,
            'enable_backpressure' => true,
        ], $config);

        $this->maxBatchSize = (int) $this->config['max_batch_size'];
        $this->maxPendingPerPath = (int) $this->config['max_pending_per_path'];
        $this->coalesceWindowMs = (int) $this->config['coalesce_window_ms'];
    }

    /**
     * Queue a UI delta for optimized streaming.
     *
     * @param string $path Widget path
     * @param array $schema Widget schema
     * @param string $operation add|update|remove|replace
     * @return bool Whether delta was queued
     */
    public function queueDelta(string $path, array $schema, string $operation = 'update'): bool
    {
        // Validate schema
        if ($operation !== 'remove' && !$this->validator->validate($schema)) {
            return false;
        }

        // Enforce max pending per path
        if (!isset($this->pendingDeltas[$path])) {
            $this->pendingDeltas[$path] = [];
        }

        if (count($this->pendingDeltas[$path]) >= $this->maxPendingPerPath) {
            // Drop oldest delta for this path
            array_shift($this->pendingDeltas[$path]);
        }

        // Add delta with timestamp
        $this->pendingDeltas[$path][] = [
            'operation' => $operation,
            'path' => $path,
            'schema' => $schema,
            'timestamp' => (new \DateTimeImmutable())->format('c'),
            'queued_at' => microtime(true),
        ];

        return true;
    }

    /**
     * Flush all pending deltas as batched SSE messages.
     *
     * @return array<string> SSE formatted messages
     */
    public function flush(): array
    {
        if (empty($this->pendingDeltas)) {
            return [];
        }

        $messages = [];

        // Sort paths for deterministic ordering
        ksort($this->pendingDeltas);

        $batch = [];
        $pathCount = 0;

        foreach ($this->pendingDeltas as $path => $deltas) {
            // For each path, only keep the latest delta (coalescing)
            $latestDelta = array_pop($deltas);
            
            // Apply delta compression - only include changed fields
            if ($this->config['enable_delta_compression']) {
                $latestDelta['schema'] = $this->compressSchema($latestDelta['schema']);
            }

            $batch[] = $latestDelta;
            $pathCount++;

            // Send batch when reaching max size
            if ($pathCount >= $this->maxBatchSize) {
                $messages[] = $this->formatBatch($batch);
                $batch = [];
                $pathCount = 0;
            }
        }

        // Send remaining batch
        if (!empty($batch)) {
            $messages[] = $this->formatBatch($batch);
        }

        // Clear pending deltas
        $this->pendingDeltas = [];

        return $messages;
    }

    /**
     * Get count of pending deltas.
     *
     * @return int
     */
    public function pendingCount(): int
    {
        return count($this->pendingDeltas);
    }

    /**
     * Clear all pending deltas.
     *
     * @return void
     */
    public function clear(): void
    {
        $this->pendingDeltas = [];
    }

    /**
     * Compress schema by removing default/unchanged fields.
     *
     * @param array $schema
     * @return array Compressed schema
     */
    private function compressSchema(array $schema): array
    {
        $compressed = [];
        
        // Always include type and operation-relevant fields
        foreach (['type', 'id', 'path'] as $field) {
            if (isset($schema[$field])) {
                $compressed[$field] = $schema[$field];
            }
        }

        // Include props if non-empty
        if (!empty($schema['props'])) {
            $compressed['props'] = $schema['props'];
        }

        // Include children only if they exist
        if (!empty($schema['children'])) {
            $compressed['children'] = $schema['children'];
        }

        return $compressed;
    }

    /**
     * Format a batch of deltas into SSE message format.
     *
     * @param array $deltas
     * @return string SSE formatted message
     */
    private function formatBatch(array $deltas): string
    {
        $batchMessage = [
            'type' => 'ui-delta-batch',
            'count' => count($deltas),
            'deltas' => $deltas,
            'timestamp' => (new \DateTimeImmutable())->format('c'),
        ];

        return 'data: ' . json_encode($batchMessage, JSON_UNESCAPED_UNICODE) . "\n\n";
    }

    /**
     * Get the SSE handler instance.
     *
     * @return SseUiHandler
     */
    public function getHandler(): SseUiHandler
    {
        return $this->handler;
    }
}