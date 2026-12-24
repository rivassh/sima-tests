<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class CandidateTableComponentTest extends TestCase
{
    use RefreshDatabase;
    public function test_candidate_table_renders_candidates(): void
    {
        $candidates = [
            [
                'full_name' => 'ali rezaei',
                'email' => 'ali@example.com',
                'phone' => '09123456789',
                'skills' => ['php', 'laravel'],
                'status' => 'applied',
                'experience_years' => 3,
                'source' => 'linkedin',
                'created_at' => '2026-01-15 10:00:00',
            ],
            [
                'full_name' => 'sara ahmadi',
                'email' => 'sara@example.com',
                'phone' => '—',
                'skills' => ['vue'],
                'status' => 'reviewed',
                'experience_years' => null,
                'source' => 'website',
                'created_at' => null,
            ],
        ];

        $html = view('components.candidate-table', [
            'candidates' => $candidates,
        ])->render();

        $this->assertStringContainsString('ali rezaei', $html);
        $this->assertStringContainsString('sara ahmadi', $html);
        $this->assertStringContainsString('ali@example.com', $html);
        $this->assertStringContainsString('php', $html);
        $this->assertStringContainsString('laravel', $html);
        $this->assertStringContainsString('vue', $html);
        $this->assertStringContainsString('applied', $html);
        $this->assertStringContainsString('reviewed', $html);
        $this->assertStringContainsString('3 سال', $html);
        $this->assertStringContainsString('linkedin', $html);
        $this->assertStringContainsString('table', strtolower($html));
    }

    public function test_candidate_table_shows_empty_state_when_no_candidates(): void
    {
        $html = view('components.candidate-table', [
            'candidates' => [],
        ])->render();

        $this->assertStringContainsString('کاندیدی یافت نشد', $html);
    }

    public function test_candidate_table_includes_actions_column_when_enabled(): void
    {
        $html = view('components.candidate-table', [
            'candidates' => [
                ['full_name' => 'ali', 'email' => 'a@b.com', 'skills' => [], 'status' => 'applied'],
            ],
            'showActions' => true,
        ])->render();

        $this->assertStringContainsString('عملیات', $html);
    }
}
