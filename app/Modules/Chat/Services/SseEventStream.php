<?php

namespace App\Modules\Chat\Services;

/**
 * task-wbs-015 — hardened SSE writer for the chat completions endpoint.
 *
 * Guarantees a well-formed, terminated stream:
 *   - every event is framed as `event: ...` + `data: ...` + blank line,
 *   - an opening comment flushes upstream buffers before the first token,
 *   - a mid-stream Throwable becomes an `error` event followed by `done`,
 *   - generation stops as soon as the client disconnects,
 *   - `done` is always the last event, even when the generator ends early.
 */
class SseEventStream
{
    /** @var callable(string): void */
    private $writer;

    /** @var callable(): bool */
    private $isAborted;

    public function __construct(?callable $writer = null, ?callable $isAborted = null)
    {
        $this->writer = $writer ?? static function (string $chunk): void {
            echo $chunk;

            if (ob_get_level() > 0) {
                @ob_flush();
            }

            flush();
        };

        $this->isAborted = $isAborted ?? static fn (): bool => connection_aborted() === 1;
    }

    /**
     * @param  iterable<array{event?: string, data?: mixed}>  $events
     * @param  (callable(\Throwable): void)|null  $onError
     */
    public function emit(iterable $events, ?callable $onError = null): void
    {
        ($this->writer)(": connected\n\n");

        $terminal = false;

        try {
            foreach ($events as $event) {
                if (($this->isAborted)()) {
                    return;
                }

                $name = (string) ($event['event'] ?? 'message');
                $terminal = $terminal || $name === 'done';

                ($this->writer)(self::encode($name, $event['data'] ?? null));
            }
        } catch (\Throwable $e) {
            if ($onError !== null) {
                try {
                    $onError($e);
                } catch (\Throwable) {
                    // Reporting must never prevent the stream from terminating.
                }
            }

            ($this->writer)(self::encode('error', [
                'message' => $e->getMessage(),
                'type' => 'stream_error',
            ]));
            ($this->writer)(self::encode('done', ['message' => '[DONE]']));

            return;
        }

        if (! $terminal && ! ($this->isAborted)()) {
            ($this->writer)(self::encode('done', ['message' => '[DONE]']));
        }
    }

    public static function encode(string $event, mixed $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return 'event: '.$event."\n".'data: '.($json === false ? 'null' : $json)."\n\n";
    }
}
