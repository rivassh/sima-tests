<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Modules\HR\Services\FargostarCaseService;
use App\Services\Integration\WorkflowAdapterInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FargostarCaseController extends Controller
{
    public function __construct(
        protected FargostarCaseService $caseService,
        protected WorkflowAdapterInterface $workflow
    ) {}

    public function index(Request $request, string $bucket): JsonResponse
    {
        if (! config('processmaker.enabled')) {
            return response()->json([
                'success' => false,
                'message' => 'ProcessMaker integration is disabled.',
                'data' => [],
            ], 503);
        }

        if (! in_array($bucket, ['drafts', 'sent', 'inbox'], true)) {
            return response()->json([
                'message' => 'Invalid case bucket.',
            ], 400);
        }

        $result = $this->caseService->listCases($bucket, $request->user()?->id);

        if (! ($result['success'] ?? false)) {
            return response()->json($result, 502);
        }

        return response()->json($result);
    }

    public function complete(Request $request, string $caseId): JsonResponse
    {
        if (! config('processmaker.enabled')) {
            return response()->json([
                'message' => 'ProcessMaker integration is disabled.',
            ], 503);
        }

        $tasks = $this->workflow->getActiveTasks($caseId);

        if (! ($tasks['success'] ?? false) || empty($tasks['tasks'])) {
            return response()->json([
                'message' => 'No active task found for this case.',
            ], 404);
        }

        $taskId = $tasks['tasks'][0]['id'] ?? $tasks['tasks'][0]['task_id'] ?? null;

        if (! $taskId) {
            return response()->json([
                'message' => 'Active task id is missing.',
            ], 502);
        }

        $result = $this->workflow->completeTask((string) $taskId, $request->input('data', []));

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'message' => $result['error'] ?? 'ProcessMaker unavailable.',
            ], 502);
        }

        return response()->json([
            'message' => 'Case task completed.',
            'case_id' => $caseId,
            'task_id' => $taskId,
        ]);
    }
}
