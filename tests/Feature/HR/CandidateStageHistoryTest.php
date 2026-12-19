<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\Candidate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature coverage for applicant pipeline stage history (task-wbs-024):
 *  - transitionTo() records a candidate_stage_histories row
 *  - no-op transitions (same stage) record nothing
 *  - updateStatus() keeps BC (invalid values ignored) and records history
 *  - GET /api/v1/hr/candidates/{id}/stage-history returns pipeline + history
 */
class CandidateStageHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function makeCandidate(string $status = Candidate::STATUS_APPLIED): Candidate
    {
        $candidate = new Candidate;
        $candidate->id = (string) Str::uuid();
        $candidate->external_id = 'ext-'.Str::uuid()->toString();
        $candidate->full_name = 'تست متقاضی';
        $candidate->source = 'manual';
        $candidate->status = $status;
        $candidate->save();

        return $candidate;
    }

    public function test_transition_records_history_row(): void
    {
        $admin = User::factory()->create();
        $candidate = $this->makeCandidate();

        $changed = $candidate->transitionTo(Candidate::STATUS_REVIEWED, (string) $admin->id, 'بررسی اولیه انجام شد');

        $this->assertTrue($changed);
        $this->assertSame(Candidate::STATUS_REVIEWED, $candidate->fresh()->status);
        $this->assertDatabaseHas('candidate_stage_histories', [
            'candidate_id' => $candidate->id,
            'from_stage' => Candidate::STATUS_APPLIED,
            'to_stage' => Candidate::STATUS_REVIEWED,
            'changed_by' => $admin->id,
            'reason' => 'بررسی اولیه انجام شد',
        ]);
    }

    public function test_noop_transition_records_no_history(): void
    {
        $candidate = $this->makeCandidate();

        $changed = $candidate->transitionTo(Candidate::STATUS_APPLIED);

        $this->assertFalse($changed);
        $this->assertSame(0, $candidate->stageHistories()->count());
    }

    public function test_update_status_records_history_and_ignores_invalid_values(): void
    {
        $candidate = $this->makeCandidate();

        $candidate->updateStatus('banana');
        $this->assertSame(Candidate::STATUS_APPLIED, $candidate->status);
        $this->assertSame(0, $candidate->stageHistories()->count());

        $candidate->updateStatus(Candidate::STATUS_SHORTLISTED);
        $this->assertSame(Candidate::STATUS_SHORTLISTED, $candidate->status);
        $this->assertSame(1, $candidate->stageHistories()->count());
    }

    public function test_stage_history_endpoint_returns_pipeline_and_history(): void
    {
        $admin = User::factory()->create();
        $candidate = $this->makeCandidate();
        $candidate->transitionTo(Candidate::STATUS_REVIEWED, (string) $admin->id);
        $candidate->transitionTo(Candidate::STATUS_SHORTLISTED, (string) $admin->id);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/hr/candidates/{$candidate->id}/stage-history");

        $response->assertOk()
            ->assertJsonPath('data.candidate_id', $candidate->id)
            ->assertJsonPath('data.current_stage', Candidate::STATUS_SHORTLISTED)
            ->assertJsonCount(2, 'data.history')
            ->assertJsonPath('data.history.0.to_stage', Candidate::STATUS_SHORTLISTED)
            ->assertJsonPath('data.history.1.to_stage', Candidate::STATUS_REVIEWED);

        $this->assertNotEmpty($response->json('data.pipeline_stages'));
    }

    public function test_stage_history_endpoint_404s_for_unknown_candidate(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/hr/candidates/'.Str::uuid().'/stage-history')
            ->assertNotFound();
    }
}
