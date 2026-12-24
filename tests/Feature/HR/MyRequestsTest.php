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
 * Feature coverage for PM4 request visibility (Faragostar-style process list):
 *  - GET /api/v1/my-requests
 *  - GET /api/v1/my-requests/{requestId}
 *  - POST /api/v1/my-requests/sync
 */
class MyRequestsTest extends TestCase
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

    private function makePm4Submission(User $user, string $requestId, string $status = FormSubmission::STATUS_SUBMITTED): FormSubmission
    {
        $assignment = FormAssignment::create([
            'title' => 'درخواست تستی فرآیندмекер',
            'type' => FormAssignment::TYPE_PROCESSMAKER,
            'checklist_items' => [],
            'processmaker_process_id' => 'proc-test-123',
            'created_by' => $user->id,
            'assigned_to_type' => FormAssignment::ASSIGNEE_USER,
            'assigned_to_ids' => [$user->id],
            'status' => FormAssignment::STATUS_ACTIVE,
        ]);

        return FormSubmission::create([
            'form_assignment_id' => $assignment->id,
            'user_id' => $user->id,
            'status' => $status,
            'submitted_at' => now(),
            'pm4_request_id' => $requestId,
            'pm4_process_id' => 'proc-test-123',
            'pm4_task_id' => 'task-test-456',
            'pm4_sync_status' => FormSubmission::PM4_SYNC_SYNCED,
            'pm4_synced_at' => now(),
        ]);
    }

    private function mockWorkflow(array $pm4Status, array $pm4Tasks): void
    {
        $this->mock(WorkflowAdapterInterface::class, function (Mockery\MockInterface $mock) use ($pm4Status, $pm4Tasks) {
            $mock->shouldReceive('getProcessStatus')
                ->andReturn($pm4Status);
            $mock->shouldReceive('getActiveTasks')
                ->andReturn($pm4Tasks);
        });
    }

    public function test_my_requests_requires_authentication(): void
    {
        $this->getJson('/api/v1/my-requests')->assertStatus(401);
    }

    public function test_my_requests_returns_user_pm4_requests(): void
    {
        $user = $this->makeUser();
        $submission = $this->makePm4Submission($user, 'pm4-req-001');

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => ['title' => 'Test Request']],
            ['success' => true, 'tasks' => [
                ['id' => 'task-1', 'name' => 'Review form', 'status' => 'ACTIVE'],
                ['id' => 'task-2', 'name' => 'Approve', 'status' => 'COMPLETED'],
            ]]
        );

        $this->actingAs($user)
            ->getJson('/api/v1/my-requests')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.pending_tasks', 1)
            ->assertJsonPath('data.0.pm4_request_id', 'pm4-req-001')
            ->assertJsonPath('data.0.pm4_status', 'ACTIVE')
            ->assertJsonPath('data.0.task_count', 2)
            ->assertJsonPath('data.0.active_task_count', 1);
    }

    public function test_my_requests_excludes_other_users_requests(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();

        $this->makePm4Submission($owner, 'pm4-req-owner');
        $this->makePm4Submission($other, 'pm4-req-other');

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []]
        );

        $this->actingAs($owner)
            ->getJson('/api/v1/my-requests')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.pm4_request_id', 'pm4-req-owner');
    }

    public function test_my_requests_detail_returns_request_with_tasks(): void
    {
        $user = $this->makeUser();
        $this->makePm4Submission($user, 'pm4-req-detail');

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => ['variables' => []]],
            ['success' => true, 'tasks' => [
                ['id' => 'task-1', 'name' => 'Fill form', 'status' => 'ACTIVE', 'due_date' => null],
            ]]
        );

        $this->actingAs($user)
            ->getJson('/api/v1/my-requests/pm4-req-detail')
            ->assertOk()
            ->assertJsonPath('data.pm4_request_id', 'pm4-req-detail')
            ->assertJsonPath('data.pm4_status', 'ACTIVE')
            ->assertJsonPath('data.task_count', 1)
            ->assertJsonPath('data.tasks.0.name', 'Fill form');
    }

    public function test_my_requests_detail_404_for_other_users_request(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();

        $this->makePm4Submission($owner, 'pm4-req-owner');

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []]
        );

        $this->actingAs($other)
            ->getJson('/api/v1/my-requests/pm4-req-owner')
            ->assertStatus(404);
    }

    public function test_my_requests_sync_endpoint(): void
    {
        $user = $this->makeUser();
        $this->makePm4Submission($user, 'pm4-req-sync');

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []]
        );

        $this->actingAs($user)
            ->postJson('/api/v1/my-requests/sync')
            ->assertOk()
            ->assertJsonPath('data.0.request_id', 'pm4-req-sync');
    }

    public function test_my_requests_empty_when_no_pm4_submissions(): void
    {
        $user = $this->makeUser();

        $this->mockWorkflow(
            ['success' => true, 'status' => 'ACTIVE', 'data' => []],
            ['success' => true, 'tasks' => []]
        );

        $this->actingAs($user)
            ->getJson('/api/v1/my-requests')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('data', []);
    }
}
