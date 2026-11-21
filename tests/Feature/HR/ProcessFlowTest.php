<?php

declare(strict_types=1);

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
 * Feature coverage for Faragostar-style PM4 process visibility:
 *  - GET /api/v1/inbox (user's pending PM4 tasks)
 *  - GET /api/v1/process-list (admin-only all PM4 requests)
 */
class ProcessFlowTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        return User::factory()->create();
    }

    private function makeAdmin(): User
    {
        Role::create([
            'name' => 'admin',
            'guard_name' => 'web',
            'display_name' => 'System Administrator',
        ]);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function makePm4Submission(User $user, array $pm4Fields = []): FormSubmission
    {
        $assignment = FormAssignment::create([
            'title' => 'درخواست تستی فرآیندмеکر',
            'type' => FormAssignment::TYPE_PROCESSMAKER,
            'checklist_items' => [],
            'processmaker_process_id' => $pm4Fields['process_id'] ?? 'proc-test-123',
            'created_by' => $user->id,
            'assigned_to_type' => FormAssignment::ASSIGNEE_USER,
            'assigned_to_ids' => [$user->id],
            'status' => FormAssignment::STATUS_ACTIVE,
        ]);

        return FormSubmission::create([
            'form_assignment_id' => $assignment->id,
            'user_id' => $user->id,
            'status' => FormSubmission::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'pm4_request_id' => $pm4Fields['request_id'] ?? 'pm4-req-'.strtoupper(uniqid()),
            'pm4_process_id' => $pm4Fields['process_id'] ?? 'proc-test-123',
            'pm4_task_id' => $pm4Fields['task_id'] ?? 'task-test-'.strtoupper(uniqid()),
            'pm4_sync_status' => FormSubmission::PM4_SYNC_SYNCED,
            'pm4_synced_at' => now(),
        ]);
    }

    private function mockWorkflow(array $getStatus, array $getTasks, array $getTask): void
    {
        $this->mock(WorkflowAdapterInterface::class, function (Mockery\MockInterface $mock) use ($getStatus, $getTasks, $getTask) {
            $mock->shouldReceive('getProcessStatus')
                ->andReturn($getStatus);
            $mock->shouldReceive('getActiveTasks')
                ->andReturn($getTasks);
            $mock->shouldReceive('getTask')
                ->andReturn($getTask);
        });
    }

    public function test_inbox_requires_authentication(): void
    {
        $this->getJson('/api/v1/inbox')->assertStatus(401);
    }

    public function test_inbox_returns_user_active_tasks(): void
    {
        $user = $this->makeUser();
        $submission = $this->makePm4Submission($user, [
            'task_id' => 'task-active-001',
        ]);

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []],
            ['success' => true, 'task' => [
                'id' => 'task-active-001',
                'name' => 'Review form',
                'status' => 'ACTIVE',
                'priority' => 'high',
                'due_date' => now()->addDays(2)->toDateString(),
                'description' => 'Please review the submitted form.',
            ]]
        );

        $this->actingAs($user)
            ->getJson('/api/v1/inbox')
            ->assertOk()
            ->assertJsonPath('meta.active', 1)
            ->assertJsonPath('data.0.pm4_task_id', 'task-active-001')
            ->assertJsonPath('data.0.task_name', 'Review form')
            ->assertJsonPath('data.0.is_active', true)
            ->assertJsonPath('data.0.submission_id', $submission->id);
    }

    public function test_inbox_excludes_other_users_tasks(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();

        $this->makePm4Submission($owner, ['task_id' => 'task-owner']);
        $this->makePm4Submission($other, ['task_id' => 'task-other']);

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []],
            ['success' => true, 'task' => [
                'id' => 'task-owner', 'name' => 'Owner task', 'status' => 'ACTIVE',
            ]]
        );

        $this->actingAs($owner)
            ->getJson('/api/v1/inbox')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.pm4_task_id', 'task-owner');
    }

    public function test_inbox_includes_inactive_tasks(): void
    {
        $user = $this->makeUser();
        $this->makePm4Submission($user, ['task_id' => 'task-inactive']);

        $this->mockWorkflow(
            ['success' => true, 'status' => 'COMPLETED', 'data' => []],
            ['success' => true, 'tasks' => []],
            ['success' => true, 'task' => [
                'id' => 'task-inactive', 'name' => 'Old task', 'status' => 'COMPLETED',
            ]]
        );

        $this->actingAs($user)
            ->getJson('/api/v1/inbox')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.active', 0)
            ->assertJsonPath('meta.inactive', 1);
    }

    public function test_inbox_handles_pm4_error_gracefully(): void
    {
        $user = $this->makeUser();
        $this->makePm4Submission($user, ['task_id' => 'task-error']);

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []],
            ['success' => false, 'error' => 'Task not found.']
        );

        $this->actingAs($user)
            ->getJson('/api/v1/inbox')
            ->assertOk();
    }

    public function test_process_list_requires_admin(): void
    {
        $user = $this->makeUser();

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []],
            ['success' => true, 'task' => []]
        );

        $this->actingAs($user)
            ->getJson('/api/v1/process-list')
            ->assertStatus(403);
    }

    public function test_process_list_returns_all_requests_for_admin(): void
    {
        $admin = $this->makeAdmin();
        $user1 = $this->makeUser();
        $user2 = $this->makeUser();

        $this->makePm4Submission($user1, ['request_id' => 'pm4-req-admin-1']);
        $this->makePm4Submission($user2, ['request_id' => 'pm4-req-admin-2']);

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []],
            ['success' => true, 'task' => ['id' => 'task-1', 'name' => 'Task 1', 'status' => 'ACTIVE']]
        );

        $this->actingAs($admin)
            ->getJson('/api/v1/process-list')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
    }

    public function test_process_list_paginates(): void
    {
        $admin = $this->makeAdmin();

        for ($i = 0; $i < 25; $i++) {
            $user = $this->makeUser();
            $this->makePm4Submission($user, ['request_id' => 'pm4-pagination-'.$i]);
        }

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []],
            ['success' => true, 'task' => ['id' => 'task', 'name' => 'Task', 'status' => 'ACTIVE']]
        );

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/process-list?per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 25)
            ->assertJsonCount(10, 'data');
    }

    public function test_process_list_search_filters_by_user_and_title(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $user->update(['name' => 'Alice Johnson']);

        $assignment = FormAssignment::create([
            'title' => 'درخواست-review-فوری',
            'type' => FormAssignment::TYPE_PROCESSMAKER,
            'checklist_items' => [],
            'created_by' => $user->id,
            'assigned_to_type' => FormAssignment::ASSIGNEE_USER,
            'assigned_to_ids' => [$user->id],
            'status' => FormAssignment::STATUS_ACTIVE,
        ]);

        FormSubmission::create([
            'form_assignment_id' => $assignment->id,
            'user_id' => $user->id,
            'status' => FormSubmission::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'pm4_request_id' => 'pm4-search-test',
            'pm4_process_id' => 'proc-test',
            'pm4_task_id' => 'task-search',
            'pm4_sync_status' => FormSubmission::PM4_SYNC_SYNCED,
            'pm4_synced_at' => now(),
        ]);

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []],
            ['success' => true, 'task' => ['id' => 'task-search', 'name' => 'Search task', 'status' => 'ACTIVE']]
        );

        $this->actingAs($admin)
            ->getJson('/api/v1/process-list?search=Alice')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_unauthenticated_user_cannot_access_process_list(): void
    {
        $this->getJson('/api/v1/process-list')->assertStatus(401);
    }
}
