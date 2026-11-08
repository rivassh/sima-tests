<?php

namespace App\Http\Controllers;

use App\Services\AI\Streaming\SseUiHandler;
use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\AI\DTO\ChatCompletionRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

class SseStreamingController extends Controller
{
    /**
     * Stream UI deltas for the dashboard.
     *
     * Endpoint: GET /api/ui/stream
     *
     * Streams UI delta events to the frontend for real-time UI updates.
     */
    public function stream()
    {
        $client = app(LLMClientInterface::class);

        $messages = [
            ['role' => 'system', 'content' => 'You are a UI schema generator. Generate JSON widget schemas for the ســـیــمـا dashboard.'],
            ['role' => 'user', 'content' => request('prompt', 'Generate a dashboard widget')],
        ];

        $handler = new SseUiHandler($client);

        return response()->stream(function () use ($handler, $messages) {
            foreach ($handler->streamUiDeltas($messages) as $chunk) {
                echo $chunk;
                flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    /**
     * Get performance metrics for the streaming pipeline.
     *
     * Endpoint: GET /api/ui/streaming/metrics
     *
     * Returns performance metrics for the UI streaming pipeline.
     */
    public function metrics()
    {
        $optimizer = app('ui.schema_validator');

        return response()->json([
            'status' => 'ok',
            'timestamp' => now()->toIso8601String(),
            'service' => 'sim-ui-streaming',
            'version' => '1.0',
        ]);
    }

    /**
     * Get widget count from dashboard store.
     *
     * Endpoint: GET /api/dashboard/widgets
     *
     * Returns total widget count and list of widgets.
     */
    public function widgets()
    {
        $widgets = [
            ['id' => 1, 'type' => 'container', 'title' => 'Dashboard'],
            ['id' => 2, 'type' => 'card', 'title' => 'System Metrics'],
            ['id' => 3, 'type' => 'grid', 'title' => 'Widget Grid'],
            ['id' => 4, 'type' => 'form', 'title' => 'Search Form'],
            ['id' => 5, 'type' => 'chart', 'title' => 'Analytics Chart'],
        ];

        return response()->json([
            'total' => count($widgets),
            'widgets' => $widgets,
        ]);
    }
}