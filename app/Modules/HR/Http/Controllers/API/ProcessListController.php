<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\HR\Models\FormSubmission;
use App\Services\Integration\WorkflowAdapterInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProcessListController extends Controller
{
    public function __construct(
        protected WorkflowAdapterInterface $workflow
    ) {}

    /**
     * List all PM4 process requests across the system (Faragostar-style process list).
     * Admin-only: shows every PM4-linked submission with enriched PM4 status.
     */
    public function index(Request $request): JsonResponse
    {
        if (! $this->isAdmin($request->user())) {
            abort(403);
        }

        $query = FormSubmission::query()
            ->with(['user', 'assignment' => function ($q) {
                $q->withTrashed();
            }])
            ->whereNotNull('pm4_request_id')
            ->orderByDesc('updated_at');

        if ($request->filled('status')) {
            $query->where('submission_status', $request->string('status'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$search}%"))
                    ->orWhereHas('assignment', fn ($a) => $a->where('title', 'like', "%{$search}%"));
            });
        }

        $submissions = $query->paginate(
            min(max((int) $request->input('per_page', 20), 1), 100)
        );

        $requests = $submissions->getCollection()->map(function (FormSubmission $submission) {
            $requestId = $submission->pm4_request_id;
            $taskId = $submission->pm4_task_id;

            $statusResult = $this->workflow->getProcessStatus($requestId);
            $pm4Status = $statusResult['success'] ? ($statusResult['status'] ?? 'unknown') : 'unknown';

            $taskResult = $this->workflow->getTask($taskId);
            $taskData = $taskResult['success'] ? ($taskResult['task'] ?? []) : [];

            return [
                'id' => $requestId,
                'pm4_request_id' => $requestId,
                'pm4_process_id' => $submission->pm4_process_id,
                'pm4_task_id' => $taskId,
                'submission_id' => $submission->id,
                'user_id' => $submission->user_id,
                'user_name' => optional($submission->user)->name,
                'user_email' => optional($submission->user)->email,
                'assignment_id' => $submission->form_assignment_id,
                'assignment_title' => optional($submission->assignment)->title,
                'submission_status' => $submission->status,
                'pm4_status' => $pm4Status,
                'task_name' => $taskData['name'] ?? null,
                'task_status' => $taskData['status'] ?? null,
                'pm4_sync_status' => $submission->pm4_sync_status,
                'pm4_synced_at' => optional($submission->pm4_synced_at)->toIso8601String(),
                'pm4_last_error' => $submission->pm4_last_error,
                'created_at' => optional($submission->created_at)->toIso8601String(),
                'updated_at' => optional($submission->updated_at)->toIso8601String(),
            ];
        });

        return response()->json([
            'data' => $requests->values()->all(),
            'meta' => [
                'current_page' => $submissions->currentPage(),
                'last_page' => $submissions->lastPage(),
                'total' => $submissions->total(),
                'per_page' => $submissions->perPage(),
            ],
        ]);
    }

    protected function isAdmin(?User $user): bool
    {
        return (bool) ($user && method_exists($user, 'hasRole') && $user->hasRole('admin'));
    }
}
