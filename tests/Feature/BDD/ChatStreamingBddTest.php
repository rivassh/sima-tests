<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ChatStreamingBddTest extends TestCase
{
protected function setUp(): void
    {
        parent::setUp();

        // Clear ALL cache-related container bindings to force complete re-resolution
        // RateLimiter uses Postgres connection regardless of test config
        $this->app->forgetInstance('cache');
        $this->app->forgetInstance('cache.store');
        $this->app->forgetInstance('cache.manager');
        $this->app->forgetInstance('cache.stores');

        // Override cache config to array
        $this->app['config']->set('cache.default', 'array');
        $this->app['config']->set('cache.stores.array.driver', 'array');

        // Create cache tables on Postgres connection (RateLimiter uses Postgres)
        // Use ifNotExists to avoid duplicate table errors
        if (!Schema::connection('pgsql')->hasTable('cache')) {
            Schema::connection('pgsql')->create('cache', function ($table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->bigInteger('expiration')->index();
            });
        }
        if (!Schema::connection('pgsql')->hasTable('cache_locks')) {
            Schema::connection('pgsql')->create('cache_locks', function ($table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->bigInteger('expiration')->index();
            });
        }

        Http::fake([
            'modular-mimo-adapter:8000/*' => Http::response([
                'id' => 'chatcmpl-123',
                'created' => 1700000000,
                'model' => 'youse',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => ['role' => 'assistant', 'content' => 'پاسخ کوتاه به کاربر'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 20, 'total_tokens' => 30],
            ], 200),
            'http://localhost:8000/*' => Http::response([
                'id' => 'chatcmpl-123',
                'created' => 1700000000,
                'model' => 'youse',
                'choices' => [
                    [
                        'index' => 0,
                        'message' => ['role' => 'assistant', 'content' => 'پاسخ کوتاه به کاربر'],
                        'finish_reason' => 'stop',
                    ],
                ],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 20, 'total_tokens' => 30],
            ], 200),
        ]);
    }

    #[Test]
    public function api_chat_completions_returns_sse_stream_when_stream_true(): void
    {
        $response = $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'سلام چطوری؟']],
            'stream' => true,
        ]);

        $response->assertStatus(200)
            ->assertHeaderContains('Content-Type', 'text/event-stream')
            ->assertHeaderContains('Cache-Control', 'no-cache');
    }

    #[Test]
    public function api_chat_completions_returns_json_when_stream_false(): void
    {
        $response = $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'سلام چطوری؟']],
        ]);

        $response->assertStatus(200)
            ->assertHeaderContains('Content-Type', 'application/json')
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure(['status', 'data']);
    }

    #[Test]
    public function complete_stream_yields_events(): void
    {
        $service = app(\App\Modules\Chat\Services\ChatQueryService::class);

        $eventTypes = [];
        foreach ($service->completeStream(
            messages: [['role' => 'user', 'content' => 'hello']],
            model: 'youse',
            temperature: 0.3,
        ) as $event) {
            $eventTypes[] = $event['event'] ?? null;
            if ($event['event'] === 'done') {
                break;
            }
        }

        $this->assertContains('status', $eventTypes);
        $this->assertContains('assistant_message', $eventTypes);
        $this->assertContains('done', $eventTypes);
    }

    #[Test]
    public function chat_stream_with_context_collection(): void
    {
        $service = app(\App\Modules\Chat\Services\ChatQueryService::class);

        $eventTypes = [];
        foreach ($service->completeStream(
            messages: [['role' => 'user', 'content' => 'machine learning']],
            model: 'youse',
            temperature: 0.3,
            contextCollection: 'jobvision-chat',
        ) as $event) {
            $eventTypes[] = $event['event'] ?? null;
            if ($event['event'] === 'done') {
                break;
            }
        }

        $this->assertContains('status', $eventTypes);
        $this->assertContains('assistant_message', $eventTypes);
    }
}
