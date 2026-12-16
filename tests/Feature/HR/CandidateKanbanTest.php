<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\Candidate;
use App\Models\JobPost;
use App\Models\User;
use App\Services\Talent\Pipeline\CandidatePipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CandidateKanbanTest extends TestCase
{
    use RefreshDatabase;

    private function makeCandidate(array $overrides = []): Candidate
    {
        return Candidate::create(array_merge([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-'.Str::uuid()->toString(),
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

    public function test_kanban_requires_authentication(): void
    {
        $response = $this->getJson('/api/v1/hr/candidates/kanban');

        $response->assertStatus(401);
    }

    public function test_kanban_returns_all_pipeline_columns(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/kanban');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'columns',
                'total_candidates',
            ],
        ]);

        $columns = $response->json('data.columns');
        $stageKeys = array_column(CandidatePipeline::stages(), 'key');
        $returnedKeys = array_column($columns, 'key');

        $this->assertSame($stageKeys, $returnedKeys);
        $this->assertSame(0, $response->json('data.total_candidates'));
    }

    public function test_kanban_groups_candidates_by_stage(): void
    {
        $this->actingAs(User::factory()->create());

        $applied = $this->makeCandidate(['status' => Candidate::STATUS_APPLIED, 'full_name' => 'Applied One']);
        $reviewed = $this->makeCandidate(['status' => Candidate::STATUS_REVIEWED, 'full_name' => 'Reviewed One']);
        $shortlisted = $this->makeCandidate(['status' => Candidate::STATUS_SHORTLISTED, 'full_name' => 'Shortlisted One']);

        $response = $this->getJson('/api/v1/hr/candidates/kanban');

        $response->assertStatus(200);
        $columns = $response->json('data.columns');

        $appliedCol = collect($columns)->firstWhere('key', Candidate::STATUS_APPLIED);
        $this->assertNotNull($appliedCol);
        $this->assertSame(1, $appliedCol['count']);
        $this->assertSame('Applied One', $appliedCol['candidates'][0]['full_name']);

        $reviewedCol = collect($columns)->firstWhere('key', Candidate::STATUS_REVIEWED);
        $this->assertNotNull($reviewedCol);
        $this->assertSame(1, $reviewedCol['count']);
        $this->assertSame('Reviewed One', $reviewedCol['candidates'][0]['full_name']);

        $shortlistedCol = collect($columns)->firstWhere('key', Candidate::STATUS_SHORTLISTED);
        $this->assertNotNull($shortlistedCol);
        $this->assertSame(1, $shortlistedCol['count']);
        $this->assertSame('Shortlisted One', $shortlistedCol['candidates'][0]['full_name']);

        $this->assertSame(3, $response->json('data.total_candidates'));
    }

    public function test_kanban_columns_have_labels_and_order(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/hr/candidates/kanban');

        $response->assertStatus(200);
        $columns = $response->json('data.columns');

        foreach ($columns as $index => $column) {
            $this->assertArrayHasKey('key', $column);
            $this->assertArrayHasKey('label', $column);
            $this->assertArrayHasKey('order', $column);
            $this->assertArrayHasKey('is_terminal', $column);
            $this->assertArrayHasKey('candidates', $column);
            $this->assertArrayHasKey('count', $column);
        }

        // Verify columns are sorted by order
        $orders = array_column($columns, 'order');
        $this->assertSame($orders, array_values(array_unique($orders)));
        $sorted = $orders;
        sort($sorted);
        $this->assertSame($sorted, $orders);
    }

    public function test_kanban_filters_by_job_post(): void
    {
        $this->actingAs(User::factory()->create());

        $job1 = JobPost::create([
            'external_id' => 'ext-job-1',
            'source' => 'test',
            'title' => 'Job 1',
            'company' => 'Test Co',
            'location' => 'Tehran',
            'description' => 'Job 1 description',
            'skills' => ['PHP'],
            'status' => 'active',
        ]);
        $job2 = JobPost::create([
            'external_id' => 'ext-job-2',
            'source' => 'test',
            'title' => 'Job 2',
            'company' => 'Test Co',
            'location' => 'Tehran',
            'description' => 'Job 2 description',
            'skills' => ['PHP'],
            'status' => 'active',
        ]);

        $this->makeCandidate(['status' => 'applied', 'job_post_id' => $job1->id, 'full_name' => 'Job 1 Candidate']);
        $this->makeCandidate(['status' => 'applied', 'job_post_id' => $job2->id, 'full_name' => 'Job 2 Candidate']);

        $response = $this->getJson('/api/v1/hr/candidates/kanban?job_post_id='.$job1->id);

        $response->assertStatus(200);
        $columns = $response->json('data.columns');
        $allCandidates = collect($columns)->flatMap->candidates;
        $this->assertSame(1, $allCandidates->count());
        $this->assertSame('Job 1 Candidate', $allCandidates->first()['full_name']);
    }

    public function test_kanban_excludes_archived_by_default(): void
    {
        $this->actingAs(User::factory()->create());

        $this->makeCandidate(['status' => 'applied', 'full_name' => 'Applied Candidate']);
        $this->makeCandidate(['status' => 'archived', 'full_name' => 'Archived Candidate']);

        $response = $this->getJson('/api/v1/hr/candidates/kanban');

        $response->assertStatus(200);
        $columns = $response->json('data.columns');
        $allCandidates = collect($columns)->flatMap->candidates;
        $this->assertSame(1, $allCandidates->count());
        $this->assertSame('Applied Candidate', $allCandidates->first()['full_name']);
        $this->assertSame(1, $response->json('data.total_candidates'));
    }
}
