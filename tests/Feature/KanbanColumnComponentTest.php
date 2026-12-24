<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class KanbanColumnComponentTest extends TestCase
{
    use RefreshDatabase;
    public function test_kanban_column_renders_title_and_count(): void
    {
        $html = view('components.kanban-column', [
            'title' => 'درخواست داده',
            'status' => 'applied',
            'candidates' => [
                ['full_name' => 'ali', 'email' => 'a@b.com'],
                ['full_name' => 'sara', 'email' => 'c@d.com'],
            ],
        ])->render();

        $this->assertStringContainsString('درخواست داده', $html);
        $this->assertStringContainsString('2', $html);
        $this->assertStringContainsString('ali', $html);
        $this->assertStringContainsString('sara', $html);
        $this->assertStringContainsString('kanban-column--applied', $html);
    }

    public function test_kanban_column_shows_empty_state_when_no_candidates(): void
    {
        $html = view('components.kanban-column', [
            'title' => 'شورت‌لیست',
            'status' => 'shortlisted',
            'candidates' => [],
        ])->render();

        $this->assertStringContainsString('شورت‌لیست', $html);
        $this->assertStringContainsString('خالی', $html);
    }

    public function test_kanban_column_uses_explicit_count_when_provided(): void
    {
        $html = view('components.kanban-column', [
            'title' => 'بررسی شده',
            'status' => 'reviewed',
            'candidates' => [
                ['full_name' => 'ali'],
            ],
            'count' => 7,
        ])->render();

        $this->assertStringContainsString('7', $html);
    }
}
