<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatUrlPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);

        $this->actingAs(User::factory()->create());
    }

    public function test_chat_page_without_id_starts_a_new_chat(): void
    {
        $this->get('/chat')
            ->assertOk()
            ->assertSee('const INITIAL_CHAT_ID = null;', false);
    }

    public function test_chat_page_receives_the_chat_id_from_the_url(): void
    {
        $chatId = '019a0f4c-4f7c-7c1e-9b4f-2f1e6d5c8a90';

        $this->get("/chat/{$chatId}")
            ->assertOk()
            ->assertSee('const INITIAL_CHAT_ID = "'.$chatId.'";', false);
    }

    public function test_chat_history_route_is_not_swallowed_by_the_optional_chat_id_segment(): void
    {
        $this->get('/chat/history')
            ->assertOk()
            ->assertSee('سوابق گفتگو');
    }
}