<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\HR\Models\FormSubmission;
use App\Services\Integration\WorkflowAdapterInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProcessInboxController extends Controller
{
    public function __construct(
        protected WorkflowAdapterInterface $workflow
    ) {}

    /**
     * List the authenticated user's pending PM4 tasks (Faragostar-style inbox).
     * Returns active tasks linked to the user's form submissions, enriched
     * with PM4 task details and request context.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $submissions = FormSubmission::query()
            ->with(['assignment' => function ($q) {
                $q->withTrashed();
            }])
            ->where('user_id', $user->id)
            ->whereNotNull('pm4_task_id')
            ->orderByDesc('updated_at')
            ->get();

        $tasks = $submissions->map(function (FormSubmission $submission) {
            $taskId = $submission->pm4_task_id;
            $requestId = $submission->pm4_request_id;

            $taskResult = $this->workflow->getTask($taskId);

            if (! ($taskResult['success'] ?? false)) {
                return [
                    'id' => $taskId,
                    'pm4_task_id' => $taskId,
                    'pm4_request_id' => $requestId,
                    'submission_id' => $submission->id,
                    'assignment_id' => $submission->form_assignment_id,
                    'assignment_title' => optional($submission->assignment)->title,
                    'assignment_type' => optional($submission->assignment)->type,
                    'submission_status' => $submission->status,
                    'pm4_status' => 'unknown',
                    'task_name' => null,
                    'task_description' => null,
                    'due_date' => null,
                    'priority' => null,
                    'error' => $taskResult['error'] ?? 'Unable to fetch task from PM4.',
                    'created_at' => optional($submission->created_at)->toIso8601String(),
                    'updated_at' => optional($submission->updated_at)->toIso8601String(),
                ];
            }

            $taskData = $taskResult['task'] ?? [];
            $isActive = ($taskData['status'] ?? '') === 'ACTIVE';

            return [
                'id' => $taskId,
                'pm4_task_id' => $taskId,
                'pm4_request_id' => $requestId,
                'submission_id' => $submission->id,
                'assignment_id' => $submission->form_assignment_id,
                'assignment_title' => optional($submission->assignment)->title,
                'assignment_type' => optional($submission->assignment)->type,
                'submission_status' => $submission->status,
                'pm4_status' => $taskData['status'] ?? 'unknown',
                'task_name' => $taskData['name'] ?? null,
                'task_description' => $taskData['description'] ?? null,
                'due_date' => $taskData['due_date'] ?? null,
                'priority' => $taskData['priority'] ?? null,
                'is_active' => $isActive,
                'error' => null,
                'created_at' => optional($submission->created_at)->toIso8601String(),
                'updated_at' => optional($submission->updated_at)->toIso8601String(),
            ];
        });

        $activeTasks = $tasks->where('is_active', true)->values()->all();
        $inactiveTasks = $tasks->where('is_active', false)->values()->all();

        return response()->json([
            'data' => $activeTasks,
            'meta' => [
                'total' => $tasks->count(),
                'active' => count($activeTasks),
                'inactive' => count($inactiveTasks),
            ],
        ]);
    }
}
