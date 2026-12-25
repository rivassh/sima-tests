<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\User;
use App\Services\Integration\WorkflowAdapterInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Feature coverage for Fargostar (ProcessMaker-backed) case management:
 *  - GET /api/v1/hr/fargostar/cases/{bucket}   (drafts, sent, inbox)
 *  - POST /api/v1/hr/fargostar/cases/{caseId}/complete
 *  - Validation (invalid bucket, disabled ProcessMaker)
 */
class FargostarCaseTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        return User::factory()->create();
    }

    private function mockWorkflow(array $syncState): void
    {
        $this->mock(WorkflowAdapterInterface::class, function (Mockery\MockInterface $mock) use ($syncState) {
            $mock->shouldReceive('syncState')
                ->andReturn($syncState);
            $mock->shouldReceive('getActiveTasks')
                ->andReturn(['success' => true, 'tasks' => []]);
            $mock->shouldReceive('completeTask')
                ->andReturn(['success' => true]);
        });
    }

    public function test_cases_require_authentication(): void
    {
        $this->getJson('/api/v1/hr/fargostar/cases/drafts')->assertStatus(401);
    }

    public function test_invalid_bucket_returns_400(): void
    {
        $user = $this->makeUser();

        $this->mockWorkflow(['success' => true, 'requests' => []]);

        $this->actingAs($user)
            ->getJson('/api/v1/hr/fargostar/cases/invalid')
            ->assertStatus(400)
            ->assertJsonPath('message', 'Invalid case bucket.');
    }

    public function test_list_returns_empty_when_no_pm4_requests(): void
    {
        $user = $this->makeUser();

        $this->mockWorkflow([
            'success' => true,
            'requests' => [],
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/hr/fargostar/cases/drafts')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total', 0)
            ->assertJson(['data' => []]);
    }

    public function test_list_filters_by_fargostar_process_ids(): void
    {
        config([
            'processmaker.process_ids.fargostar_case.process_id' => '2',
            'processmaker.process_ids.fargostar_case.label' => 'فراگستر - پرونده',
        ]);

        $user = $this->makeUser();

        $this->mockWorkflow([
            'success' => true,
            'requests' => [
                [
                    'id' => 'req-fg-1',
                    'process_id' => '2',   // fargostar_case process_id from env
                    'status' => 'DRAFT',
                    'current_task' => 'Review',
                    'created_at' => now()->toIso8601String(),
                    'data' => ['user_id' => $user->id, 'user_name' => $user->name],
                ],
                [
                    'id' => 'req-other',
                    'process_id' => '999',  // not a fargostar process
                    'status' => 'ACTIVE',
                    'current_task' => 'Other',
                    'created_at' => now()->toIso8601String(),
                    'data' => ['user_id' => $user->id, 'user_name' => $user->name],
                ],
            ],
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/hr/fargostar/cases/drafts')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.CaseNumber', 'req-fg-1')
            ->assertJsonPath('data.0.Process', 'فراگستر - پرونده');
    }

    public function test_list_filters_by_user_for_drafts_and_sent(): void
    {
        config([
            'processmaker.process_ids.fargostar_case.process_id' => '2',
            'processmaker.process_ids.fargostar_case.label' => 'فراگستر - پرونده',
        ]);

        $user = $this->makeUser();
        $otherUser = $this->makeUser();

        $this->mockWorkflow([
            'success' => true,
            'requests' => [
                [
                    'id' => 'req-mine',
                    'process_id' => '2',
                    'status' => 'DRAFT',
                    'created_at' => now()->toIso8601String(),
                    'data' => ['user_id' => $user->id],
                ],
                [
                    'id' => 'req-other',
                    'process_id' => '2',
                    'status' => 'DRAFT',
                    'created_at' => now()->toIso8601String(),
                    'data' => ['user_id' => $otherUser->id],
                ],
            ],
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/hr/fargostar/cases/drafts')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.CaseNumber', 'req-mine');
    }

    public function test_list_returns_502_when_pm4_unavailable(): void
    {
        $user = $this->makeUser();

        $this->mockWorkflow([
            'success' => false,
            'error' => 'Connection to ProcessMaker failed.',
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/hr/fargostar/cases/drafts')
            ->assertStatus(502);
    }

    public function test_complete_returns_404_when_no_active_task(): void
    {
        $user = $this->makeUser();

        $this->mock(WorkflowAdapterInterface::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('getActiveTasks')
                ->andReturn(['success' => true, 'tasks' => []]);
        });

        $this->actingAs($user)
            ->postJson('/api/v1/hr/fargostar/cases/case-123/complete', [])
            ->assertStatus(404)
            ->assertJsonPath('message', 'No active task found for this case.');
    }

    public function test_complete_returns_503_when_pm4_disabled(): void
    {
        config(['processmaker.enabled' => false]);

        $user = $this->makeUser();

        $this->actingAs($user)
            ->postJson('/api/v1/hr/fargostar/cases/case-123/complete', [])
            ->assertStatus(503)
            ->assertJsonPath('message', 'ProcessMaker integration is disabled.');
    }

    public function test_index_returns_503_when_pm4_disabled(): void
    {
        config(['processmaker.enabled' => false]);

        $user = $this->makeUser();

        $this->actingAs($user)
            ->getJson('/api/v1/hr/fargostar/cases/drafts')
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }
}
