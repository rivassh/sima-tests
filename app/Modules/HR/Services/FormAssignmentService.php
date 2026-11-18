<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\FormAssignment;
use App\Modules\HR\Models\FormSubmission;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;


class FormAssignmentService
{
    public function __construct(
        protected FormNotificationService $notifications
    ) {}

    public function create(array $data, User $creator): FormAssignment
    {
        $this->guardProcessmakerLinkage($data['type'] ?? null, $data['processmaker_process_id'] ?? null);

        return DB::transaction(function () use ($data, $creator): FormAssignment {
            $assignment = FormAssignment::create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'],
                'form_schema' => $data['form_schema'] ?? null,
                'checklist_items' => $data['checklist_items'] ?? null,
                'processmaker_process_id' => $data['processmaker_process_id'] ?? null,
                'created_by' => $creator->id,
                'assigned_to_type' => $data['assigned_to_type'],
                'assigned_to_ids' => array_values($data['assigned_to_ids'] ?? []),
                'status' => $data['status'] ?? FormAssignment::STATUS_ACTIVE,
                'due_date' => $data['due_date'] ?? null,
                'settings' => $data['settings'] ?? null,
            ]);

            $assignees = $this->resolveAssignees($assignment);
            $this->syncSubmissionsAndNotify($assignment, $assignees);

            return $assignment->fresh(['creator', 'submissions']);
        });
    }

    public function update(FormAssignment $assignment, array $data): FormAssignment
    {
        $effectiveType = $data['type'] ?? $assignment->type;
        $effectiveProcessId = array_key_exists('processmaker_process_id', $data)
            ? $data['processmaker_process_id']
            : $assignment->processmaker_process_id;

        $this->guardProcessmakerLinkage($effectiveType, $effectiveProcessId);

        return DB::transaction(function () use ($assignment, $data): FormAssignment {
            $assignment->fill(collect($data)->only([
                'title',
                'description',
                'type',
                'form_schema',
                'checklist_items',
                'processmaker_process_id',
                'assigned_to_type',
                'assigned_to_ids',
                'status',
                'due_date',
                'settings',
            ])->toArray());
            $assignment->save();

            if (array_key_exists('assigned_to_type', $data) || array_key_exists('assigned_to_ids', $data)) {
                $assignees = $this->resolveAssignees($assignment);
                $this->syncSubmissionsAndNotify($assignment, $assignees);
            }

            return $assignment->fresh(['creator', 'submissions']);
        });
    }

    public function archive(FormAssignment $assignment): FormAssignment
    {
        $assignment->update(['status' => FormAssignment::STATUS_ARCHIVED]);

        return $assignment;
    }

    public function assignTo(FormAssignment $assignment, string $type, array $ids): FormAssignment
    {
        $mergedIds = array_values(array_unique(array_merge(
            $assignment->assigned_to_ids ?? [],
            $ids
        )));

        $assignment->update([
            'assigned_to_type' => $type,
            'assigned_to_ids' => $mergedIds,
        ]);

        $assignees = $this->resolveAssignees($assignment);
        $this->syncSubmissionsAndNotify($assignment, $assignees);

        return $assignment->fresh();
    }

    /**
     * Ensure a processmaker-type assignment is always linked to a PM4 process.
     * Mirrors the controller-level `required_if` rule so direct service usage
     * (seeders, jobs, tests) cannot bypass the invariant.
     */
    protected function guardProcessmakerLinkage(?string $type, mixed $processId): void
    {
        if ($type !== FormAssignment::TYPE_PROCESSMAKER) {
            return;
        }

        if (empty($processId)) {
            throw ValidationException::withMessages([
                'processmaker_process_id' => 'A ProcessMaker process id is required when type is "processmaker".',
            ]);
        }
    }

    public function resolveAssignees(FormAssignment $assignment): Collection
    {
        $ids = $assignment->assigned_to_ids ?? [];

        return match ($assignment->assigned_to_type) {
            FormAssignment::ASSIGNEE_USER => User::query()
                ->whereIn('id', $ids)
                ->get(),
            FormAssignment::ASSIGNEE_DEPARTMENT => User::query()
                ->whereIn('department_id', $ids)
                ->get(),
            FormAssignment::ASSIGNEE_ROLE => $this->usersByRoles($ids),
            default => collect(),
        };
    }

    protected function usersByRoles(array $roles): Collection
    {
        if (empty($roles)) {
            return collect();
        }

        return User::query()->role($roles)->get();
    }

    protected function syncSubmissionsAndNotify(FormAssignment $assignment, Collection $assignees): void
    {
        if (! $assignment->isActive()) {
            return;
        }

        $assignees = $assignees->unique('id');

        foreach ($assignees as $user) {
            $submission = FormSubmission::firstOrCreate([
                'form_assignment_id' => $assignment->id,
                'user_id' => $user->id,
            ], [
                'status' => FormSubmission::STATUS_DRAFT,
            ]);

            // Only notify on initial assignment creation for this user
            if ($submission->wasRecentlyCreated) {
                $this->notifications->sendAssignment($assignment, $user);
            }
        }
    }

    public function stats(FormAssignment $assignment): array
    {
        $submissions = $assignment->submissions();

        $total = (clone $submissions)->count();
        $submitted = (clone $submissions)->whereIn('status', [
            FormSubmission::STATUS_SUBMITTED,
            FormSubmission::STATUS_REVIEWED,
            FormSubmission::STATUS_APPROVED,
            FormSubmission::STATUS_REJECTED,
        ])->count();
        $approved = (clone $submissions)->where('status', FormSubmission::STATUS_APPROVED)->count();
        $pending = $total - $submitted;

        return [
            'total' => $total,
            'submitted' => $submitted,
            'pending' => max($pending, 0),
            'approved' => $approved,
            'completion_rate' => $total > 0 ? round(($submitted / $total) * 100, 2) : 0.0,
        ];
    }
}
