<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\Candidate;
use App\Models\JobPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature coverage for the per-job kanban data path:
 *   GET /api/v1/hr/jobs?status=active|inactive|all
 *   GET /api/v1/hr/candidates?job_post_id=X
 *   GET /hr/candidates/{id}  (server-rendered profile)
 */
class JobPostCandidateFilterTest extends TestCase
{
    use RefreshDatabase;

    private function makeJobPost(array $overrides = []): JobPost
    {
        return JobPost::create(array_merge([
            'source' => 'jobvision',
            'title' => 'Job ' . Str::random(6),
            'company' => 'TestCo',
            'status' => 'active',
        ], $overrides));
    }

    private function makeCandidate(JobPost $jobPost, array $overrides = []): Candidate
    {
        return Candidate::create(array_merge([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-' . Str::uuid()->toString(),
            'source' => 'test',
            'job_post_id' => $jobPost->id,
            'full_name' => 'Test Candidate',
            'email' => 'candidate@example.com',
            'status' => 'applied',
            'skills' => ['PHP', 'Laravel'],
            'experience_years' => 5,
        ], $overrides));
    }

    public function test_jobs_index_requires_authentication(): void
    {
        $this->getJson('/api/v1/hr/jobs?status=active')->assertStatus(401);
    }

    public function test_jobs_active_returns_only_active_jobs(): void
    {
        $active = $this->makeJobPost(['title' => 'Active Role', 'status' => 'active']);
        $this->makeJobPost(['title' => 'Closed Role', 'status' => 'closed']);
        $this->makeJobPost(['title' => 'Draft Role', 'status' => 'draft']);

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/jobs?status=active');

        $response->assertStatus(200);
        $titles = array_column($response->json('data'), 'title');
        $this->assertSame(['Active Role'], $titles);
        $this->assertCount(1, $response->json('data'));
        $this->assertSame($active->id, $response->json('data.0.id'));
    }

    public function test_jobs_inactive_returns_closed_and_draft(): void
    {
        $this->makeJobPost(['title' => 'Active Role', 'status' => 'active']);
        $this->makeJobPost(['title' => 'Closed Role', 'status' => 'closed']);
        $this->makeJobPost(['title' => 'Draft Role', 'status' => 'draft']);

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/jobs?status=inactive');

        $response->assertStatus(200);
        $titles = array_column($response->json('data'), 'title');
        sort($titles);
        $this->assertSame(['Closed Role', 'Draft Role'], $titles);
    }

    public function test_jobs_all_returns_every_job(): void
    {
        $this->makeJobPost(['title' => 'Active Role', 'status' => 'active']);
        $this->makeJobPost(['title' => 'Closed Role', 'status' => 'closed']);
        $this->makeJobPost(['title' => 'Draft Role', 'status' => 'draft']);

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/jobs?status=all');

        $response->assertStatus(200);
        $this->assertCount(3, $response->json('data'));
    }

    public function test_jobs_include_candidate_counts_by_status(): void
    {
        $job = $this->makeJobPost();
        $this->makeCandidate($job, ['status' => 'applied']);
        $this->makeCandidate($job, ['status' => 'applied']);
        $this->makeCandidate($job, ['status' => 'shortlisted']);
        $this->makeCandidate($job, ['status' => 'rejected']);

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/jobs?status=active');

        $response->assertStatus(200);
        $data = collect($response->json('data'))->firstWhere('id', $job->id);

        $this->assertNotNull($data);
        $this->assertSame(4, $data['candidate_count']);
        $this->assertSame(2, $data['candidates_by_status']['applied']);
        $this->assertSame(1, $data['candidates_by_status']['shortlisted']);
        $this->assertSame(1, $data['candidates_by_status']['rejected']);
        $this->assertSame(0, $data['candidates_by_status']['reviewed']);
    }

    public function test_jobs_include_candidates_by_board_status_per_job(): void
    {
        $job = $this->makeJobPost();
        $this->makeCandidate($job, ['status' => 'applied', 'board_status' => 'در حال بررسی']);
        $this->makeCandidate($job, ['status' => 'applied', 'board_status' => 'در حال بررسی']);
        $this->makeCandidate($job, ['status' => 'applied', 'board_status' => 'تعین وضعیت نشده']);
        $this->makeCandidate($job, ['status' => 'applied', 'board_status' => null]);

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/jobs?status=active');

        $response->assertStatus(200);
        $data = collect($response->json('data'))->firstWhere('id', $job->id);

        $this->assertNotNull($data);
        $this->assertSame(2, $data['candidates_by_board_status']['در حال بررسی']);
        $this->assertSame(1, $data['candidates_by_board_status']['تعین وضعیت نشده']);
        // Null board_status values are skipped — the kanban only shows real
        // JobVision application-status labels.
        $this->assertArrayNotHasKey('', $data['candidates_by_board_status']);
        $this->assertArrayNotHasKey(null, $data['candidates_by_board_status']);
    }

    public function test_jobs_board_status_counts_are_scoped_per_job(): void
    {
        $jobA = $this->makeJobPost(['title' => 'Role A']);
        $jobB = $this->makeJobPost(['title' => 'Role B']);

        $this->makeCandidate($jobA, ['status' => 'applied', 'board_status' => 'در حال بررسی']);
        $this->makeCandidate($jobB, ['status' => 'applied', 'board_status' => 'پذیرفته شده']);

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/jobs?status=active');

        $response->assertStatus(200);
        $data = collect($response->json('data'));

        $a = $data->firstWhere('id', $jobA->id);
        $b = $data->firstWhere('id', $jobB->id);

        $this->assertSame(['در حال بررسی' => 1], $a['candidates_by_board_status']);
        $this->assertSame(['پذیرفته شده' => 1], $b['candidates_by_board_status']);
    }

    public function test_candidates_index_filters_by_job_post_id(): void
    {
        $jobA = $this->makeJobPost();
        $jobB = $this->makeJobPost();

        $this->makeCandidate($jobA, ['full_name' => 'Alpha', 'email' => 'alpha@example.com']);
        $this->makeCandidate($jobA, ['full_name' => 'Alpha Two', 'email' => 'alpha2@example.com']);
        $this->makeCandidate($jobB, ['full_name' => 'Beta', 'email' => 'beta@example.com']);

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates?job_post_id=' . $jobA->id . '&include_rejected=1&per_page=100');

        $response->assertStatus(200);
        $this->assertSame(2, $response->json('meta.total'));
        $names = array_column($response->json('data'), 'full_name');
        $this->assertNotContains('Beta', $names);
    }

    public function test_candidates_index_includes_board_status_in_rows(): void
    {
        $job = $this->makeJobPost();
        $this->makeCandidate($job, [
            'full_name' => 'Board Status Candidate',
            'board_status' => 'در حال بررسی',
        ]);
        $this->makeCandidate($job, [
            'full_name' => 'Null Board Status',
            'board_status' => null,
        ]);

        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates?job_post_id=' . $job->id . '&include_rejected=1&per_page=100');

        $response->assertStatus(200);
        $rows = collect($response->json('data'));

        $withStatus = $rows->firstWhere('full_name', 'Board Status Candidate');
        $this->assertNotNull($withStatus);
        $this->assertSame('در حال بررسی', $withStatus['board_status']);

        $nullStatus = $rows->firstWhere('full_name', 'Null Board Status');
        $this->assertNotNull($nullStatus);
        $this->assertNull($nullStatus['board_status']);
    }

    public function test_candidate_profile_page_renders_html_for_a_candidate(): void
    {
        $job = $this->makeJobPost(['title' => 'Laravel Role']);
        $candidate = $this->makeCandidate($job, ['full_name' => 'Sara Profile']);

        $this->actingAs(User::factory()->create());

        $response = $this->get('/hr/candidates/' . $candidate->id);

        $response->assertStatus(200);
        $response->assertSee('Sara Profile');
        $response->assertSee('Laravel Role');
    }

    public function test_candidate_profile_page_returns_404_for_unknown_candidate(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/hr/candidates/' . Str::uuid()->toString())->assertStatus(404);
    }
}