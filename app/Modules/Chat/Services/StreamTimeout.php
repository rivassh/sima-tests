<?php

namespace App\Modules\Chat\Services;

/**
 * Layer 3 — Stream timeout guard.
 *
 * Wraps any SSE generator with a hard deadline. If the generator takes
 * longer than the configured seconds (default 55), a final `error` SSE
 * event is yielded so the client knows the stream was aborted.
 *
 * Usage:
 *   $generator = $timeout->enforce($service->completeWithToolsStreaming(...));
 *
 * Design pattern: Decorator — wraps a \Generator and proxies yield()
 * while monitoring elapsed time. Adding a new guard layer is simply
 * wrapping the stream in another decorator.
 */
class StreamTimeout
{
    /**
     * Default deadline in seconds.
     * Kept below nginx's 180s proxy_read_timeout and PHP-FPM's
     * 180s request_terminate_timeout to yield a clean error
     * instead of a raw 504.
     */
    public const DEFAULT_DEADLINE = 170;

    public function __construct(protected int $deadlineSeconds = self::DEFAULT_DEADLINE)
    {
    }

    /**
     * Wrap a generator, yielding events until the deadline is reached.
     *
     * @param \Generator $generator
     * @return \Generator
     */
    public function enforce(\Generator $generator): \Generator
    {
        $start = microtime(true);

        foreach ($generator as $event) {
            if ((microtime(true) - $start) >= $this->deadlineSeconds) {
                yield [
                    'event' => 'error',
                    'data' => [
                        'message' => 'Stream timed out after ' . $this->deadlineSeconds . ' seconds.',
                        'type' => 'timeout',
                    ],
                ];
                return;
            }

            yield $event;
        }
    }
}
