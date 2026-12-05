<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * BDD Feature: Chat Error Handling
 *
 * As a QA engineer
 * I want to verify error handling for chat endpoints
 * So that failures are graceful and secure.
 */
class ChatErrorHandlingBddTest extends TestCase
{
    #[Test]
    public function malformed_json_body_returns_422(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => null]],
        ])->assertStatus(422);
    }

    #[Test]
    public function graceful_error_on_llm_provider_failure(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            '*' => Http::response([], 500),
        ]);

        $response = $this->postJson('/api/v1/chat/completions', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ]);

        $response->assertStatus(500);
        $content = $response->getContent();
        if (is_string($content)) {
            $this->assertStringNotContainsString('trace', $content);
        }
    }

    #[Test]
    public function stream_error_returns_sse_error_event(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            '*' => Http::response([], 500),
        ]);

        $response = $this->postJson('/api/v1/chat/completions?stream=true', [
            'model' => 'youse',
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ]);

        $response->assertStatus(200);
        $content = $response->getContent();
        if (is_string($content)) {
            $this->assertStringContainsString('event: error', $content);
        }
    }
}
