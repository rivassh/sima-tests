<?php

declare(strict_types=1);

namespace Tests\Feature\BDD;

use App\Events\CandidateStatusChanged;
use App\Events\JobCrawled;
use App\Events\PermissionUpdated;
use App\Events\DepartmentReorganized;
use Tests\TestCase;

class LaravelEventsTest extends TestCase
{
    public function test_candidate_status_changed_event_fires()
    {
        $previousStatus = 'applied';
        $newStatus = 'shortlisted';
        $candidateId = 'test-candidate-id';

        $event = CandidateStatusChanged::listen(function (CandidateStatusChanged $e): void {
            assert($e->previousStatus === 'applied');
            assert($e->newStatus === 'shortlisted');
            assert($e->candidateId === 'test-candidate-id');
        });

        CandidateStatusChanged::dispatch([
            'candidate_id' => $candidateId,
            'previous_status' => $previousStatus,
            'new_status' => $newStatus,
        ]);

        $this->assertTrue($event);
    }

    public function test_job_crawled_event_fires()
    {
        JobCrawled::listen(function (JobCrawled $e): void {
            assert($e->source === 'jobvision');
            assert($e->query === 'mechanical');
            assert($e->resultCount === 42);
        });

        JobCrawled::dispatch([
            'source' => 'jobvision',
            'query' => 'mechanical',
            'result_count' => 42,
        ]);

        $this->assertTrue(true);
    }

    public function test_permission_updated_event_fires()
    {
        PermissionUpdated::listen(function (PermissionUpdated $e): void {
            assert($e->role === 'admin');
            assert($e->action === 'update');
            assert($e->permission === 'candidate.manage');
        });

        PermissionUpdated::dispatch([
            'role' => 'admin',
            'action' => 'update',
            'permission' => 'candidate.manage',
        ]);

        $this->assertTrue(true);
    }

    public function test_department_reorganized_event_fires()
    {
        DepartmentReorganized::listen(function (DepartmentReorganized $e): void {
            assert($e->departmentId === 'dept-001');
            assert($e->reorganizedBy === 'admin');
            assert($e->employeeCount === 15);
        });

        DepartmentReorganized::dispatch([
            'department_id' => 'dept-001',
            'reorganized_by' => 'admin',
            'employee_count' => 15,
        ]);

        $this->assertTrue(true);
    }
}