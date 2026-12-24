<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AssessmentFormComponentTest extends TestCase
{
    use RefreshDatabase;
    public function test_assessment_form_renders_fields(): void
    {
        $html = view('components.assessment-form', [
            'assessment' => [
                'candidate_id' => 'cand-123',
                'technical_score' => 0.85,
                'cultural_score' => 0.72,
                'feedback' => 'Strong technical skills',
                'interview_notes' => ['note 1', 'note 2'],
            ],
            'action' => '/api/v1/assessments',
        ])->render();

        $this->assertStringContainsString('امتیاز فنی', $html);
        $this->assertStringContainsString('امتیاز فرهنگی', $html);
        $this->assertStringContainsString('بازخورد', $html);
        $this->assertStringContainsString('یادداشت‌های مصاحبه', $html);
        $this->assertStringContainsString('0.85', $html);
        $this->assertStringContainsString('0.72', $html);
        $this->assertStringContainsString('Strong technical skills', $html);
        $this->assertStringContainsString('/api/v1/assessments', $html);
        $this->assertStringContainsString('name="_token"', $html);
    }

    public function test_assessment_form_shows_errors(): void
    {
        $html = view('components.assessment-form', [
            'assessment' => [],
            'errors' => [
                'technical_score' => 'می‌بایست بین ۰ و ۱ باشد',
            ],
        ])->render();

        $this->assertStringContainsString('می‌بایست بین ۰ و ۱ باشد', $html);
    }

    public function test_assessment_form_includes_csrf_and_method_fields(): void
    {
        $html = view('components.assessment-form', [
            'assessment' => [],
            'method' => 'PUT',
        ])->render();

        $this->assertStringContainsString('_method', $html);
        $this->assertStringContainsString('PUT', $html);
    }
}
