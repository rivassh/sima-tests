<?php

declare(strict_types=1);

namespace Tests\Load;

use App\Services\AI\Streaming\SSEHandler;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Base load test for the SSE (server-sent events) streaming pipeline.
 *
 * Drives App\Services\AI\Streaming\SSEHandler through a deterministic in-memory
 * LLM client (MockLlmClient) so event throughput and per-event latency can be
 * measured locally without calling the external mimo-adapter.
 */
final class SseLoadTest extends TestCase
{
    use RefreshDatabase;
    public function test_sse_stream_yields_complete_event_sequence(): void
    {
        $handler = new SSEHandler(new MockLlmClient());

        $events = iterator_to_array($handler->streamChat([
            ['role' => 'user', 'content' => 'ping'],
        ]));

        $this->assertCount(7, $events);
        $this->assertStringContainsString('"type":"start"', $events[0]);
        $this->assertStringContainsString('"type":"complete"', $events[6]);
    }

    public function test_sse_streaming_throughput_baseline(): void
    {
        $handler = new SSEHandler(new MockLlmClient());
        $streams = 50;
        $expectedEventsPerStream = 7;

        $start = hrtime(true);
        $totalEvents = 0;
        for ($i = 0; $i < $streams; $i++) {
            $totalEvents += count(iterator_to_array(
                $handler->streamChat([['role' => 'user', 'content' => 'load-test-' . $i]])
            ));
        }
        $end = hrtime(true);

        $seconds = ($end - $start) / 1_000_000_000;
        $eventsPerSecond = $totalEvents / $seconds;
        $eventsPerStream = $totalEvents / $streams;

        $this->assertSame($streams * $expectedEventsPerStream, $totalEvents);
        $this->assertGreaterThan(0, $eventsPerSecond);
        $this->assertSame($expectedEventsPerStream, $eventsPerStream);

        fwrite(STDERR, sprintf(
            "[SSE load] streams=%d events=%d elapsed=%.4fs events/sec=%.1f events/stream=%d\n",
            $streams, $totalEvents, $seconds, $eventsPerSecond, $eventsPerStream
        ));
    }
}
