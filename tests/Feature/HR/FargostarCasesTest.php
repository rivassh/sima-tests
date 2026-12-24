<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Models\FormAssignment;
use App\Modules\HR\Models\FormSubmission;
use App\Services\Integration\WorkflowAdapterInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Feature coverage for fargostar case lifecycle (drafts / sent / inbox / complete).
 *
 * Phase 1: PM4 disabled returns disabled state with empty data.
 * Phase 2 (mocked here): PM4 enabled with a stubbed WorkflowAdapterInterface.
 */
class FargostarCasesTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        return User::factory()->create();
    }

    private function makePm4Submission(User $user, array $pm4Fields = []): FormSubmission
    {
        $assignment = FormAssignment::create([
            'title' => 'درخواست تستی فارگوستار',
            'type' => FormAssignment::TYPE_PROCESSMAKER,
            'checklist_items' => [],
            'processmaker_process_id' => $pm4Fields['process_id'] ?? 'proc-fg-123',
            'created_by' => $user->id,
            'assigned_to_type' => FormAssignment::ASSIGNEE_USER,
            'assigned_to_ids' => [$user->id],
            'status' => FormAssignment::STATUS_ACTIVE,
        ]);

        return FormSubmission::create([
            'form_assignment_id' => $assignment->id,
            'user_id' => $user->id,
            'status' => $pm4Fields['status'] ?? FormSubmission::STATUS_DRAFT,
            'submitted_at' => now(),
            'pm4_request_id' => $pm4Fields['request_id'] ?? 'fg-req-'.strtoupper(uniqid()),
            'pm4_process_id' => $pm4Fields['process_id'] ?? 'proc-fg-123',
            'pm4_task_id' => $pm4Fields['task_id'] ?? 'fg-task-'.strtoupper(uniqid()),
            'pm4_sync_status' => FormSubmission::PM4_SYNC_SYNCED,
            'pm4_synced_at' => now(),
        ]);
    }

    private function mockWorkflow(array $getTask, ?array $completeTask = null): void
    {
        $this->mock(WorkflowAdapterInterface::class, function (Mockery\MockInterface $mock) use ($getTask, $completeTask) {
            $mock->shouldReceive('getTask')
                ->andReturn($getTask);
            if ($completeTask !== null) {
                $mock->shouldReceive('completeTask')
                    ->andReturn($completeTask);
            }
        });
    }

    public function test_fargostar_drafts_requires_authentication(): void
    {
        $this->getJson('/api/v1/hr/fargostar/cases/drafts')->assertStatus(401);
    }

    public function test_fargostar_sent_requires_authentication(): void
    {
        $this->getJson('/api/v1/hr/fargostar/cases/sent')->assertStatus(401);
    }

    public function test_fargostar_inbox_requires_authentication(): void
    {
        $this->getJson('/api/v1/hr/fargostar/cases/inbox')->assertStatus(401);
    }

    public function test_fargostar_complete_requires_authentication(): void
    {
        $this->postJson('/api/v1/hr/fargostar/cases/fg-req-001/complete')->assertStatus(401);
    }

    public function test_fargostar_returns_disabled_when_pm4_not_configured(): void
    {
        $user = $this->makeUser();

        config(['processmaker.enabled' => false]);

        $this->actingAs($user)
            ->getJson('/api/v1/hr/fargostar/cases/drafts')
            ->assertOk()
            ->assertJsonPath('disabled', true)
            ->assertJsonPath('data', []);

        $this->actingAs($user)
            ->getJson('/api/v1/hr/fargostar/cases/sent')
            ->assertOk()
            ->assertJsonPath('disabled', true)
            ->assertJsonPath('data', []);

        $this->actingAs($user)
            ->getJson('/api/v1/hr/fargostar/cases/inbox')
            ->assertOk()
            ->assertJsonPath('disabled', true)
            ->assertJsonPath('data', []);
    }

    public function test_fargostar_complete_returns_disabled_when_pm4_not_configured(): void
    {
        $user = $this->makeUser();

        config(['processmaker.enabled' => false]);

        $this->actingAs($user)
            ->postJson('/api/v1/hr/fargostar/cases/fg-req-001/complete')
            ->assertOk()
            ->assertJsonPath('disabled', true);
    }

    public function test_fargostar_complete_403_for_other_users_case(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();

        $this->makePm4Submission($owner, ['request_id' => 'fg-req-owner']);

        config(['processmaker.enabled' => true]);

        $this->actingAs($other)
            ->postJson('/api/v1/hr/fargostar/cases/fg-req-owner/complete', [
                'description' => 'complete',
            ])
            ->assertStatus(403);
    }

    public function test_fargostar_complete_marks_submission_synced(): void
    {
        $user = $this->makeUser();
        $submission = $this->makePm4Submission($user, [
            'request_id' => 'fg-req-complete',
            'task_id' => 'fg-task-complete',
        ]);

        config(['processmaker.enabled' => true]);

        $this->mockWorkflow([
            'success' => true,
            'task' => ['id' => 'fg-task-complete', 'name' => 'Complete task', 'status' => 'COMPLETED'],
        ], [
            'success' => true,
        ]);

        $this->actingAs($user)
            ->postJson('/api/v1/hr/fargostar/cases/fg-req-complete/complete', [
                'description' => 'Done.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Task completed.');

        $this->assertDatabaseHas('form_submissions', [
            'id' => $submission->id,
            'pm4_sync_status' => FormSubmission::PM4_SYNC_SYNCED,
        ]);
    }
}
