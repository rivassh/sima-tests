<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Modules\HR\Models\FormSubmission;
use App\Modules\HR\Services\FormSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="HR Form Submissions",
 *     description="HR form submission reviews — pending, approve, reject, resync"
 * )
 */
class FormSubmissionReviewController extends Controller
{
    public function __construct(
        protected FormSubmissionService $submissionService
    ) {}

    /**
     * Pending submissions.
     *
     * @OA\Get(
     *     path="/api/v1/hr/form-submissions/pending-review",
     *     tags={"HR Form Submissions"},
     *     summary="Pending submissions",
     *     description="List pending form submissions for review.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Pending submissions",
     *         @OA\JsonContent(type="object")
     *     )
     * )
     */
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

    /**
     * Approve a submission.
     *
     * @OA\Post(
     *     path="/api/v1/hr/form-submissions/{id}/approve",
     *     tags={"HR Form Submissions"},
     *     summary="Approve submission",
     *     description="Approve a form submission.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\RequestBody(
     *         @OA\JsonContent(
     *             @OA\Property(property="notes", type="string", maxLength=2000)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Submission approved",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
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

    /**
     * Reject a submission.
     *
     * @OA\Post(
     *     path="/api/v1/hr/form-submissions/{id}/reject",
     *     tags={"HR Form Submissions"},
     *     summary="Reject submission",
     *     description="Reject a form submission.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\RequestBody(
     *         @OA\JsonContent(
     *             @OA\Property(property="notes", type="string", maxLength=2000)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Submission rejected",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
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
     * Retry PM4 sync for a submission.
     *
     * @OA\Post(
     *     path="/api/v1/hr/form-submissions/{id}/resync",
     *     tags={"HR Form Submissions"},
     *     summary="Resync submission",
     *     description="Retry PM4 sync for a submission.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Submission resynced",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=403, description="Not authorized"),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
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
