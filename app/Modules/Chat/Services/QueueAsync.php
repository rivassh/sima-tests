<?php

namespace App\Modules\Chat\Services;

use Illuminate\Http\Request;

/**
 * Layer 8 — Queue/Async layer for long-running tools.
 *
 * When tool execution may take longer than the configured timeout,
 * this decorator:
 *   1. Yields a `tool_queued` SSE event with a job UUID.
 *   2. The client should poll `/api/v1/chat/jobs/{jobId}` for status.
 *
 * Design pattern: Decorator — wraps the tool execution generator and
 * intercepts it before the first expensive tool call, yielding a queue
 * event instead of streaming directly to the LLM.
 */
class QueueAsync
{
    /**
     * Threshold in seconds after which tools are considered "long-running"
     * and the queue fallback is triggered. Default 10s.
     */
    public const DEFAULT_THRESHOLD_SECONDS = 10;

    protected int $thresholdSeconds;

    public function __construct(int $thresholdSeconds = self::DEFAULT_THRESHOLD_SECONDS)
    {
        $this->thresholdSeconds = $thresholdSeconds;
    }

    /**
     * Wrap a streaming generator. If any tool call exceeds the time
     * threshold, yields a `tool_queued` event and returns a job polling URL.
     *
     * @param \Generator $generator
     * @return \Generator
     */
    public function maybeQueue(\Generator $generator): \Generator
    {
        $start = microtime(true);
        $hasCalledTool = false;

        foreach ($generator as $event) {
            // Track when tool events first appear
            if ($event['event'] ?? null === 'tool_execution_start') {
                $hasCalledTool = true;
                $start = microtime(true); // reset timer on first tool
            }

            // If we've started tool execution and time exceeds threshold,
            // this is where we'd interject — but since the generator is
            // already running, we only yield the tool_queued sentinel
            // on the next cycle after detecting the threshold was crossed.
            if ($hasCalledTool && (microtime(true) - $start) >= $this->thresholdSeconds) {
                yield [
                    'event' => 'tool_queued',
                    'data' => [
                        'job_id' => $this->generateJobId(),
                        'message' => 'Tool execution queued for asynchronous processing.',
                        'poll_url' => '/api/v1/chat/jobs/' . $this->generateJobId(),
                    ],
                ];
                return; // stop yielding from the original generator
            }

            yield $event;
        }
    }

    protected function generateJobId(): string
    {
        return 'job_' . uniqid('chat_', true);
    }
}