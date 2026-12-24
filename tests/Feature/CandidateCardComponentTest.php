<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class CandidateCardComponentTest extends TestCase
{
    use RefreshDatabase;
    public function test_candidate_card_renders_candidate_details(): void
    {
        $html = view('components.candidate-card', [
            'candidate' => [
                'full_name' => 'ali rezaei',
                'email' => 'ali@example.com',
                'phone' => '09123456789',
                'skills' => ['php', 'laravel', 'vue'],
                'status' => 'shortlisted',
                'experience_years' => 5,
                'source' => 'linkedin',
                'created_at' => '2026-01-15 10:00:00',
            ],
        ])->render();

        $this->assertStringContainsString('ali rezaei', $html);
        $this->assertStringContainsString('ali@example.com', $html);
        $this->assertStringContainsString('09123456789', $html);
        $this->assertStringContainsString('php', $html);
        $this->assertStringContainsString('laravel', $html);
        $this->assertStringContainsString('vue', $html);
        $this->assertStringContainsString('shortlisted', $html);
        $this->assertStringContainsString('5 سال', $html);
        $this->assertStringContainsString('linkedin', $html);
        $this->assertStringContainsString('status-shortlisted', $html);
    }

    public function test_candidate_card_handles_missing_optional_fields(): void
    {
        $html = view('components.candidate-card', [
            'candidate' => [
                'full_name' => 'sara ahmadi',
                'email' => 'sara@example.com',
            ],
        ])->render();

        $this->assertStringContainsString('sara ahmadi', $html);
        $this->assertStringContainsString('sara@example.com', $html);
        $this->assertStringContainsString('—', $html);
    }

    public function test_candidate_card_truncates_skills_to_four(): void
    {
        $html = view('components.candidate-card', [
            'candidate' => [
                'full_name' => 'test user',
                'email' => 'test@example.com',
                'skills' => ['a', 'b', 'c', 'd', 'e', 'f'],
            ],
        ])->render();

        $this->assertStringContainsString('class="skill-badge" x-text="\'a\'">a', $html);
        $this->assertStringContainsString('class="skill-badge" x-text="\'b\'">b', $html);
        $this->assertStringContainsString('class="skill-badge" x-text="\'c\'">c', $html);
        $this->assertStringContainsString('class="skill-badge" x-text="\'d\'">d', $html);
        $this->assertStringNotContainsString('class="skill-badge" x-text="\'e\'">e', $html);
        $this->assertStringNotContainsString('class="skill-badge" x-text="\'f\'">f', $html);
        $this->assertStringContainsString('+ 2', $html);
    }
}
