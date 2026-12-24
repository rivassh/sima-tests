<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Chat\Contracts\StructuredResponse;
use App\Modules\Chat\Http\Controllers\ChatController;
use App\Modules\Chat\Services\ChatQueryService;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ChatControllerStaticStreamTest extends TestCase
{
    use RefreshDatabase;
    public function test_static_stream_emits_contract_valid_structured_payload(): void
    {
        $controller = new ChatController($this->createMock(ChatQueryService::class));

        $method = new \ReflectionMethod($controller, 'streamStaticResponse');
        $method->setAccessible(true);

        $response = $method->invoke($controller, "پاسخ کوتاه.\n\n## گام بعدی\n- تماس بگیرید");

        ob_start();
        $response->sendContent();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('event: assistant_message', $output);
        $this->assertSame(1, preg_match('/^data: (.+)$/m', $output, $matches));

        $data = json_decode($matches[1], true);
        $this->assertIsArray($data, 'assistant_message data must be JSON');
        $this->assertIsArray($data['structured'] ?? null, 'FAQ stream must carry a structured payload');
        $this->assertSame([], StructuredResponse::validate($data['structured']));
        $this->assertSame('پاسخ کوتاه.', $data['structured']['summary']);
        $this->assertSame('گام بعدی', $data['structured']['sections'][0]['title']);
    }
}
