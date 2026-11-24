<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\HR\Models\FormAssignment;
use App\Modules\HR\Services\FormAssignmentService;
use App\Notifications\HR\FormAssignmentNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="HR Form Assignments",
 *     description="HR form assignments — index, store, show, update, destroy, assign, submissions, stats"
 * )
 */
class FormAssignmentController extends Controller
{
    public function __construct(
        protected FormAssignmentService $assignmentService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = FormAssignment::query()->with(['creator'])->withCount('submissions');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type'));
        }

        if ($request->filled('created_by')) {
            $query->where('created_by', $request->integer('created_by'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $assignments = $query->orderByDesc('created_at')
            ->paginate(min(max((int) $request->input('per_page', 20), 1), 100));

        return response()->json([
            'data' => $assignments->items(),
            'meta' => [
                'current_page' => $assignments->currentPage(),
                'last_page' => $assignments->lastPage(),
                'total' => $assignments->total(),
                'per_page' => $assignments->perPage(),
            ],
        ]);
    }

    /**
     * Store a form assignment.
     *
     * @OA\Post(
     *     path="/api/v1/hr/form-assignments",
     *     tags={"HR Form Assignments"},
     *     summary="Create form assignment",
     *     description="Store a form assignment.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Form assignment created",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => ['required', Rule::in(['structured', 'checklist', 'processmaker'])],
            'form_schema' => 'nullable|array',
            'form_schema.required' => 'sometimes|array',
            'checklist_items' => 'nullable|array',
            'checklist_items.*.key' => 'required_with:checklist_items|string',
            'checklist_items.*.label' => 'nullable|string',
            'checklist_items.*.required' => 'sometimes|boolean',
            'processmaker_process_id' => ['nullable', 'required_if:type,processmaker', 'string', 'max:255'],
            'assigned_to_type' => ['required', Rule::in(['user', 'department', 'role'])],
            'assigned_to_ids' => 'required|array|min:1',
            'assigned_to_ids.*' => 'required',
            'due_date' => 'nullable|date',
            'settings' => 'nullable|array',
        ]);

        $assignment = $this->assignmentService->create($validated, $request->user());

        return response()->json([
            'data' => $assignment,
        ], 201);
    }

    public function show(string $id): JsonResponse
    {
        $assignment = FormAssignment::with(['creator', 'submissions.user'])->withCount('submissions')->findOrFail($id);

        return response()->json([
            'data' => $assignment,
            'stats' => $this->assignmentService->stats($assignment),
        ]);
    }

    /**
     * Update a form assignment.
     *
     * @OA\Put(
     *     path="/api/v1/hr/form-assignments/{id}",
     *     tags={"HR Form Assignments"},
     *     summary="Update form assignment",
     *     description="Update a form assignment.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Form assignment updated",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $assignment = FormAssignment::findOrFail($id);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'type' => ['sometimes', Rule::in(['structured', 'checklist', 'processmaker'])],
            'form_schema' => 'nullable|array',
            'checklist_items' => 'nullable|array',
            'processmaker_process_id' => ['nullable', 'required_if:type,processmaker', 'string', 'max:255'],
            'assigned_to_type' => ['sometimes', Rule::in(['user', 'department', 'role'])],
            'assigned_to_ids' => 'sometimes|array|min:1',
            'status' => ['sometimes', Rule::in(['active', 'archived'])],
            'due_date' => 'nullable|date',
            'settings' => 'nullable|array',
        ]);

        $assignment = $this->assignmentService->update($assignment, $validated);

        return response()->json([
            'data' => $assignment,
        ]);
    }

    /**
     * Remove a form assignment.
     *
     * @OA\Delete(
     *     path="/api/v1/hr/form-assignments/{id}",
     *     tags={"HR Form Assignments"},
     *     summary="Delete form assignment",
     *     description="Remove a form assignment.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Form assignment archived",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
    public function destroy(string $id): JsonResponse
    {
        $assignment = FormAssignment::findOrFail($id);
        $this->assignmentService->archive($assignment);

        return response()->json([
            'message' => 'Form assignment archived.',
        ]);
    }

    /**
     * Assign form assignment to users/departments/roles.
     *
     * @OA\Post(
     *     path="/api/v1/hr/form-assignments/{id}/assign",
     *     tags={"HR Form Assignments"},
     *     summary="Assign form assignment",
     *     description="Assign form assignment.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"assigned_to_type","assigned_to_ids"},
     *             @OA\Property(property="assigned_to_type", type="string"),
     *             @OA\Property(property="assigned_to_ids", type="array", @OA\Items(type="string"))
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Form assignment assigned",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function assign(Request $request, string $id): JsonResponse
    {
        $assignment = FormAssignment::findOrFail($id);

        $validated = $request->validate([
            'assigned_to_type' => ['required', Rule::in(['user', 'department', 'role'])],
            'assigned_to_ids' => 'required|array|min:1',
        ]);

        $assignment = $this->assignmentService->assignTo(
            $assignment,
            $validated['assigned_to_type'],
            $validated['assigned_to_ids']
        );

        return response()->json([
            'data' => $assignment,
        ]);
    }

    public function send(Request $request, string $id): JsonResponse
    {
        $assignment = FormAssignment::findOrFail($id);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        $user = User::findOrFail($validated['user_id']);

        app(\App\Modules\HR\Services\FormSubmissionService::class)->getOrCreate($assignment, $user);

        Notification::send($user, new FormAssignmentNotification($assignment));

        $link = rtrim((string) config('app.url'), '/').'/hr/my-forms/'.$assignment->id;

        Log::info('FormAssignment: completion link sent', [
            'assignment_id' => $assignment->id,
            'assignment_title' => $assignment->title,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'completion_link' => $link,
        ]);

        return response()->json([
            'message' => 'لینک تکمیل فرم برای کاربر ارسال شد.',
            'link' => $link,
        ]);
    }

    /**
     * List submissions for a form assignment.
     *
     * @OA\Get(
     *     path="/api/v1/hr/form-assignments/{id}/submissions",
     *     tags={"HR Form Assignments"},
     *     summary="List submissions",
     *     description="List submissions for a form assignment.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Submissions",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
    public function submissions(Request $request, string $id): JsonResponse
    {
        $assignment = FormAssignment::findOrFail($id);

        $query = $assignment->submissions()->with(['user', 'reviewer', 'files']);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        $submissions = $query->orderByDesc('updated_at')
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
     * Get assignment stats.
     *
     * @OA\Get(
     *     path="/api/v1/hr/form-assignments/{id}/stats",
     *     tags={"HR Form Assignments"},
     *     summary="Assignment stats",
     *     description="Get assignment stats.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         @OA\Schema(type="string")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Stats",
     *         @OA\JsonContent(type="object")
     *     ),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
    public function stats(string $id): JsonResponse
    {
        $assignment = FormAssignment::findOrFail($id);

        return response()->json([
            'data' => $this->assignmentService->stats($assignment),
        ]);
    }
}
