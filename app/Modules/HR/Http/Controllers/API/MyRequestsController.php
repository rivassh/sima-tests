<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\HR\Models\FormSubmission;
use App\Services\Integration\WorkflowAdapterInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MyRequestsController extends Controller
{
    public function __construct(
        protected WorkflowAdapterInterface $workflow
    ) {}

    /**
     * List PM4 requests linked to the current user's form submissions,
     * enriched with PM4 status and active tasks.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $submissions = FormSubmission::query()
            ->with(['assignment' => function ($q) {
                $q->withTrashed();
            }])
            ->where('user_id', $user->id)
            ->whereNotNull('pm4_request_id')
            ->orderByDesc('updated_at')
            ->get();

        $requests = $submissions->map(function (FormSubmission $submission) {
            $requestId = $submission->pm4_request_id;

            $status = $this->workflow->getProcessStatus($requestId);
            $tasks = $this->workflow->getActiveTasks($requestId);

            $pm4Tasks = [];
            if (($tasks['success'] ?? false) && is_array($tasks['tasks'] ?? null)) {
                $pm4Tasks = array_values($tasks['tasks']);
            }

            $activeTask = null;
            foreach ($pm4Tasks as $task) {
                if (($task['status'] ?? '') === 'ACTIVE') {
                    $activeTask = $task;
                    break;
                }
            }

            return [
                'id' => $requestId,
                'pm4_request_id' => $requestId,
                'pm4_process_id' => $submission->pm4_process_id,
                'pm4_task_id' => $submission->pm4_task_id,
                'submission_id' => $submission->id,
                'assignment_id' => $submission->form_assignment_id,
                'assignment_title' => optional($submission->assignment)->title,
                'assignment_type' => optional($submission->assignment)->type,
                'submission_status' => $submission->status,
                'pm4_status' => $status['success'] ? ($status['status'] ?? 'unknown') : 'unknown',
                'pm4_sync_status' => $submission->pm4_sync_status,
                'pm4_synced_at' => optional($submission->pm4_synced_at)->toIso8601String(),
                'pm4_last_error' => $submission->pm4_last_error,
                'active_task' => $activeTask,
                'tasks' => $pm4Tasks,
                'task_count' => count($pm4Tasks),
                'active_task_count' => count(array_filter($pm4Tasks, fn ($t) => ($t['status'] ?? '') === 'ACTIVE')),
                'created_at' => optional($submission->created_at)->toIso8601String(),
                'updated_at' => optional($submission->updated_at)->toIso8601String(),
            ];
        });

        $pendingCount = $requests->sum('active_task_count');

        return response()->json([
            'data' => $requests->values()->all(),
            'meta' => [
                'total' => $requests->count(),
                'pending_tasks' => (int) $pendingCount,
            ],
        ]);
    }

    /**
     * Get detail of a single PM4 request linked to the current user.
     */
    public function show(Request $request, string $requestId): JsonResponse
    {
        $user = $request->user();

        $submission = FormSubmission::query()
            ->with(['assignment' => function ($q) {
                $q->withTrashed();
            }])
            ->where('user_id', $user->id)
            ->where('pm4_request_id', $requestId)
            ->firstOrFail();

        $status = $this->workflow->getProcessStatus($requestId);
        $tasks = $this->workflow->getActiveTasks($requestId);

        $pm4Tasks = [];
        if (($tasks['success'] ?? false) && is_array($tasks['tasks'] ?? null)) {
            $pm4Tasks = array_values($tasks['tasks']);
        }

        $pm4Status = $status['success'] ? ($status['status'] ?? 'unknown') : 'unknown';
        $pm4Data = $status['success'] ? ($status['data'] ?? []) : [];

        return response()->json([
            'data' => [
                'id' => $requestId,
                'pm4_request_id' => $requestId,
                'pm4_process_id' => $submission->pm4_process_id,
                'pm4_task_id' => $submission->pm4_task_id,
                'submission_id' => $submission->id,
                'assignment_id' => $submission->form_assignment_id,
                'assignment_title' => optional($submission->assignment)->title,
                'assignment_type' => optional($submission->assignment)->type,
                'submission_status' => $submission->status,
                'pm4_status' => $pm4Status,
                'pm4_data' => $pm4Data,
                'pm4_sync_status' => $submission->pm4_sync_status,
                'pm4_synced_at' => optional($submission->pm4_synced_at)->toIso8601String(),
                'pm4_last_error' => $submission->pm4_last_error,
                'tasks' => $pm4Tasks,
                'task_count' => count($pm4Tasks),
                'active_task_count' => count(array_filter($pm4Tasks, fn ($t) => ($t['status'] ?? '') === 'ACTIVE')),
                'created_at' => optional($submission->created_at)->toIso8601String(),
                'updated_at' => optional($submission->updated_at)->toIso8601String(),
            ],
        ]);
    }

    /**
     * Manually sync PM4 state for the current user's linked requests.
     */
    public function sync(Request $request): JsonResponse
    {
        $user = $request->user();

        $submissions = FormSubmission::query()
            ->where('user_id', $user->id)
            ->whereNotNull('pm4_request_id')
            ->get();

        $results = $submissions->map(function (FormSubmission $submission) {
            $requestId = $submission->pm4_request_id;

            $status = $this->workflow->getProcessStatus($requestId);
            $tasks = $this->workflow->getActiveTasks($requestId);

            $pm4Status = $status['success'] ? ($status['status'] ?? $submission->pm4_sync_status) : $submission->pm4_sync_status;

            $submission->update([
                'pm4_sync_status' => $pm4Status === $submission->pm4_sync_status
                    ? $submission->pm4_sync_status
                    : 'synced',
                'pm4_synced_at' => now(),
            ]);

            return [
                'request_id' => $requestId,
                'pm4_status' => $pm4Status,
                'task_count' => is_array($tasks['tasks'] ?? null) ? count($tasks['tasks']) : 0,
            ];
        });

        return response()->json([
            'data' => $results->values()->all(),
            'synced_at' => now()->toIso8601String(),
        ]);
    }
}
