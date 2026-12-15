<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\Candidate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CandidateResumeUploadTest extends TestCase
{
    use RefreshDatabase;

    private function makeCandidate(array $overrides = []): Candidate
    {
        return Candidate::create(array_merge([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-' . Str::uuid()->toString(),
            'source' => 'test',
            'full_name' => 'Test Candidate',
            'email' => 'candidate@example.com',
            'phone' => '0000000000',
            'location' => 'Tehran',
            'status' => 'applied',
            'skills' => ['PHP', 'Laravel'],
            'experience_years' => 5,
            'employment_type' => 'full_time',
            'education_level' => 'bachelor',
        ], $overrides));
    }

    public function test_resume_upload_requires_authentication(): void
    {
        $candidate = $this->makeCandidate();

        $response = $this->postJson("/api/v1/hr/candidates/{$candidate->id}/resume", [
            'file' => \Illuminate\Http\UploadedFile::fake()->create('resume.pdf', 100),
        ]);

        $response->assertStatus(401);
    }

    public function test_resume_upload_rejects_invalid_file_type(): void
    {
        $candidate = $this->makeCandidate();

        $this->actingAs(User::factory()->create());

        $response = $this->postJson("/api/v1/hr/candidates/{$candidate->id}/resume", [
            'file' => \Illuminate\Http\UploadedFile::fake()->create('resume.txt', 100),
        ]);

        $response->assertStatus(422);
    }

    public function test_resume_upload_rejects_oversized_file(): void
    {
        $candidate = $this->makeCandidate();

        $this->actingAs(User::factory()->create());

        $response = $this->postJson("/api/v1/hr/candidates/{$candidate->id}/resume", [
            'file' => \Illuminate\Http\UploadedFile::fake()->create('resume.pdf', 20000),
        ]);

        $response->assertStatus(422);
    }

    public function test_resume_upload_saves_file_and_updates_candidate(): void
    {
        Storage::fake('private');

        $candidate = $this->makeCandidate();

        $this->actingAs(User::factory()->create());

        $response = $this->postJson("/api/v1/hr/candidates/{$candidate->id}/resume", [
            'file' => \Illuminate\Http\UploadedFile::fake()->create('resume.pdf', 1024),
        ]);

        $response->assertStatus(201);
        $response->assertJson([
            'message' => 'Resume uploaded successfully.',
            'data' => [
                'candidate_id' => $candidate->id,
                'file_size' => 1048576,
                'mime_type' => 'application/pdf',
            ],
        ]);

        $this->assertNotNull($candidate->fresh()->resume_file);
        Storage::disk('private')->assertExists($candidate->fresh()->resume_file);
    }

    public function test_resume_upload_returns_404_for_nonexistent_candidate(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->postJson('/api/v1/hr/candidates/' . Str::uuid() . '/resume', [
            'file' => \Illuminate\Http\UploadedFile::fake()->create('resume.pdf', 100),
        ]);

        $response->assertStatus(404);
    }

    public function test_resume_status_shows_has_resume_false_before_upload(): void
    {
        $candidate = $this->makeCandidate();

        $this->actingAs(User::factory()->create());

        $response = $this->getJson("/api/v1/hr/candidates/{$candidate->id}/resume-status");

        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'candidate_id' => $candidate->id,
                'has_resume' => false,
                'resume_file' => null,
            ],
        ]);
    }

    public function test_resume_status_shows_has_resume_true_after_upload(): void
    {
        Storage::fake('private');

        $candidate = $this->makeCandidate();

        $this->actingAs(User::factory()->create());

        $this->postJson("/api/v1/hr/candidates/{$candidate->id}/resume", [
            'file' => \Illuminate\Http\UploadedFile::fake()->create('resume.pdf', 1024),
        ]);

        $response = $this->getJson("/api/v1/hr/candidates/{$candidate->id}/resume-status");

        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'candidate_id' => $candidate->id,
                'has_resume' => true,
            ],
        ]);
    }
}
