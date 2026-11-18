<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Modules\HR\Models\FormSubmission;
use App\Modules\HR\Services\FormSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FormSubmissionReviewController extends Controller
{
    public function __construct(
        protected FormSubmissionService $submissionService
    ) {}

    public function pending(Request $request): JsonResponse
    {
        $submissions = FormSubmission::query()
            ->with(['assignment', 'user', 'files'])
            ->where('status', FormSubmission::STATUS_SUBMITTED)
            ->orderByDesc('submitted_at')
            ->paginate(min(max((int) $request->input('per_page', 20), 1), 100));

        return response()->json([
            'data' => $submissions->items(),
            'meta' => [
                'current_page' => $submissions->currentPage(),
                'last_page' => $submissions->lastPage(),
                'total' => $submissions->total(),
                'per_page' => $submissions->perPage(),
            ],
        ]);
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $submission = FormSubmission::with(['assignment', 'user'])->findOrFail($id);

        $validated = $request->validate([
            'notes' => 'nullable|string|max:2000',
        ]);

        $submission = $this->submissionService->approve(
            $submission,
            $request->user(),
            $validated['notes'] ?? null
        );

        return response()->json([
            'data' => $submission,
        ]);
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $submission = FormSubmission::with(['assignment', 'user'])->findOrFail($id);

        $validated = $request->validate([
            'notes' => 'nullable|string|max:2000',
        ]);

        $submission = $this->submissionService->reject(
            $submission,
            $request->user(),
            $validated['notes'] ?? null
        );

        return response()->json([
            'data' => $submission,
        ]);
    }

    /**
     * Retry the PM4 sync for a submission. Allowed for the submission owner,
     * the assignment creator, or admin/hr roles.
     */
    public function resync(Request $request, string $id): JsonResponse
    {
        $submission = FormSubmission::with(['assignment', 'user'])->findOrFail($id);
        $user = $request->user();

        $isOwner = $submission->user_id === $user->id;
        $isCreator = $submission->assignment?->created_by === $user->id;
        $isHr = method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'hr']);

        abort_unless($isOwner || $isCreator || $isHr, 403, 'Not authorized to re-sync this submission.');

        try {
            $submission = $this->submissionService->resyncPm4($submission);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Re-sync validation failed.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'data' => $submission,
        ]);
    }
}
