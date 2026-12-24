<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class JobCardComponentTest extends TestCase
{
    use RefreshDatabase;
    public function test_job_card_renders_job_details(): void
    {
        $html = view('components.job-card', [
            'job' => [
                'title' => 'Senior PHP Developer',
                'company' => 'Tech Co',
                'location' => 'Tehran',
                'skills' => ['php', 'laravel', 'mysql'],
                'experience_years' => 5,
                'status' => 'active',
                'published_at' => '2026-01-10 09:00:00',
            ],
        ])->render();

        $this->assertStringContainsString('Senior PHP Developer', $html);
        $this->assertStringContainsString('Tech Co', $html);
        $this->assertStringContainsString('Tehran', $html);
        $this->assertStringContainsString('php', $html);
        $this->assertStringContainsString('laravel', $html);
        $this->assertStringContainsString('5 سال', $html);
        $this->assertStringContainsString('فعال', $html);
        $this->assertStringContainsString('job-status-active', $html);
    }

    public function test_job_card_handles_missing_optional_fields(): void
    {
        $html = view('components.job-card', [
            'job' => [
                'title' => 'Job Title',
            ],
        ])->render();

        $this->assertStringContainsString('Job Title', $html);
        $this->assertStringContainsString('—', $html);
    }

    public function test_job_card_shows_apply_link_when_enabled(): void
    {
        $html = view('components.job-card', [
            'job' => ['title' => 'Job'],
            'showApply' => true,
            'applyUrl' => 'https://example.com/apply',
        ])->render();

        $this->assertStringContainsString('https://example.com/apply', $html);
        $this->assertStringContainsString('ارسال درخواست', $html);
        $this->assertStringContainsString('target="_blank"', $html);
    }

    public function test_job_card_truncates_skills_to_five(): void
    {
        $html = view('components.job-card', [
            'job' => [
                'title' => 'Job',
                'skills' => ['a', 'b', 'c', 'd', 'e', 'f', 'g'],
            ],
        ])->render();

        $this->assertStringContainsString('class="skill-badge" x-text="\'a\'">a', $html);
        $this->assertStringContainsString('class="skill-badge" x-text="\'e\'">e', $html);
        $this->assertStringNotContainsString('class="skill-badge" x-text="\'f\'">f', $html);
        $this->assertStringNotContainsString('class="skill-badge" x-text="\'g\'">g', $html);
        $this->assertStringContainsString('+ 2', $html);
    }
}
