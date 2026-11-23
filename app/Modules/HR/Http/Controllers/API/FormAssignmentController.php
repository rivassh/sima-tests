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

    public function destroy(string $id): JsonResponse
    {
        $assignment = FormAssignment::findOrFail($id);
        $this->assignmentService->archive($assignment);

        return response()->json([
            'message' => 'Form assignment archived.',
        ]);
    }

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

        // Ensure the recipient can later access the form via phone verification:
        // create (or reuse) a submission owned by them so getOrCreateByPhone
        // accepts their phone number even if they are not in assigned_to_ids.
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

    public function stats(string $id): JsonResponse
    {
        $assignment = FormAssignment::findOrFail($id);

        return response()->json([
            'data' => $this->assignmentService->stats($assignment),
        ]);
    }
}
