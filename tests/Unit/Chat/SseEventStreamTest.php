<?php

declare(strict_types=1);

namespace Tests\Unit\Chat;

use App\Modules\Chat\Services\SseEventStream;
use PHPUnit\Framework\TestCase;

/**
 * task-wbs-015 — SSE stabilization.
 *
 * The chat completions endpoint must always leave the client with a
 * well-framed, terminated stream: every event has `event:` + `data:`
 * lines, a mid-stream failure is reported as an `error` event followed
 * by `done`, and nothing is written after the client disconnects.
 */
class SseEventStreamTest extends TestCase
{
    /** @var array<int, string> */
    private array $written = [];

    private function stream(?callable $isAborted = null): SseEventStream
    {
        return new SseEventStream(
            function (string $chunk): void {
                $this->written[] = $chunk;
            },
            $isAborted ?? static fn (): bool => false,
        );
    }

    private function writtenOutput(): string
    {
        return implode('', $this->written);
    }

    /**
     * @param  array<int, array{event?: string, data?: mixed}>  $events
     */
    private function generator(array $events): \Generator
    {
        foreach ($events as $event) {
            yield $event;
        }
    }

    public function test_events_are_framed_and_stream_is_terminated(): void
    {
        $this->stream()->emit($this->generator([
            ['event' => 'assistant_message', 'data' => ['content' => 'hello']],
        ]));

        $out = $this->writtenOutput();

        $this->assertStringStartsWith(": connected\n\n", $out);
        $this->assertStringContainsString("event: assistant_message\ndata: {\"content\":\"hello\"}\n\n", $out);
        $this->assertStringEndsWith("event: done\ndata: {\"message\":\"[DONE]\"}\n\n", $out);
        $this->assertStringNotContainsString("event: done\n", substr($out, 0, -strlen("event: done\ndata: {\"message\":\"[DONE]\"}\n\n")));
    }

    public function test_done_is_not_duplicated_when_generator_emits_one(): void
    {
        $this->stream()->emit($this->generator([
            ['event' => 'done', 'data' => ['message' => '[DONE]']],
        ]));

        $this->assertSame(1, substr_count($this->writtenOutput(), 'event: done'));
    }

    public function test_mid_stream_exception_emits_error_then_done_and_reports_failure(): void
    {
        $reported = [];

        $events = (function (): \Generator {
            yield ['event' => 'thinking', 'data' => []];
            throw new \RuntimeException('upstream exploded');
        })();

        $this->stream()->emit($events, function (\Throwable $e) use (&$reported): void {
            $reported[] = $e->getMessage();
        });

        $out = $this->writtenOutput();

        $this->assertSame(['upstream exploded'], $reported);
        $this->assertStringContainsString("event: thinking\ndata: []\n\n", $out);
        $this->assertStringContainsString("event: error\n", $out);
        $this->assertStringContainsString('upstream exploded', $out);
        $this->assertStringEndsWith("event: done\ndata: {\"message\":\"[DONE]\"}\n\n", $out);
    }

    public function test_nothing_is_written_after_client_disconnect(): void
    {
        $this->stream(static fn (): bool => true)->emit($this->generator([
            ['event' => 'assistant_message', 'data' => ['content' => 'never sent']],
        ]));

        $this->assertStringNotContainsString('assistant_message', $this->writtenOutput());
        $this->assertStringNotContainsString('event: done', $this->writtenOutput());
    }

    public function test_error_reporter_failure_does_not_break_termination(): void
    {
        $events = (function (): \Generator {
            yield ['event' => 'thinking', 'data' => []];
            throw new \RuntimeException('boom');
        })();

        $this->stream()->emit($events, static function (): void {
            throw new \RuntimeException('logger unavailable');
        });

        $this->assertStringEndsWith("event: done\ndata: {\"message\":\"[DONE]\"}\n\n", $this->writtenOutput());
    }
}
