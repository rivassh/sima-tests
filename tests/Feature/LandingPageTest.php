<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;
    public function test_guest_can_open_persian_rtl_landing(): void
    {
        $response = $this->get('/')->assertOk();

        $html = $response->getContent();

        $this->assertStringContainsString('lang="fa"', $html);
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('ســـیــمـا', $html);
        $this->assertStringContainsString('persona-card', $html);
    }

    public function test_landing_renders_five_persona_cards_with_disabled_states(): void
    {
        config()->set('landing.task_dashboard_url', '');

        $response = $this->get('/')->assertOk();

        $html = $response->getContent();

        $this->assertSame(5, substr_count($html, 'class="persona-card'));
        $this->assertStringContainsString('aria-disabled="true"', $html);
        $this->assertStringContainsString('به‌زودی', $html);
        $this->assertStringContainsString(url('/chat'), $html);
        $this->assertStringContainsString(url('/hr/dashboard'), $html);
    }

    public function test_task_dashboard_card_uses_configured_external_url(): void
    {
        config()->set('landing.task_dashboard_url', 'https://tasks.example.test:8080');

        $this->get('/')
            ->assertOk()
            ->assertSee('https://tasks.example.test:8080', false)
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener noreferrer"', false);
    }

    public function test_task_dashboard_card_rejects_unsafe_url_scheme(): void
    {
        config()->set('landing.task_dashboard_url', 'javascript:alert(1)');

        $response = $this->get('/')->assertOk();

        $html = $response->getContent();

        $this->assertStringNotContainsString('javascript:alert(1)', $html);
        $this->assertSame(3, substr_count($html, 'aria-disabled="true"'));
    }
}