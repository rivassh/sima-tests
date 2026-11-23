<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Modules\HR\Models\FormAssignment;
use App\Modules\HR\Models\FormSubmission;
use App\Modules\HR\Models\PersonnelDocument;
use App\Modules\HR\Services\FormSubmissionService;
use App\Modules\HR\Services\PersonnelDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MyFormsController extends Controller
{
    public function __construct(
        protected FormSubmissionService $submissionService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');

        $query = FormSubmission::query()
            ->with(['assignment', 'files'])
            ->where('user_id', $user->id);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->boolean('pending')) {
            $query->whereIn('status', [FormSubmission::STATUS_DRAFT, FormSubmission::STATUS_SUBMITTED, FormSubmission::STATUS_REJECTED]);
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

    public function verifyPhone(Request $request, string $assignmentId): JsonResponse
    {
        $validated = $request->validate([
            'phone' => 'required|string',
        ]);

        $phone = $validated['phone'];
        $normalized = $this->normalizePhone($phone);

        if (! preg_match('/^98[0-9]{10,14}$/', $normalized)) {
            return response()->json([
                'success' => false,
                'error' => 'invalid_phone',
                'message' => 'Phone number must be a valid Iranian mobile number.',
            ], 422);
        }

        $assignment = FormAssignment::findOrFail($assignmentId);

        try {
            $submission = $this->submissionService->getOrCreateByPhone($normalized, $assignment);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'error' => 'forbidden',
                'message' => $e->errors()['phone'][0] ?? 'Not authorized to access this form.',
            ], 403);
        }

        $user = $submission->user;
        $token = Str::random(32);

        cache()->put("form_session:{$token}", [
            'user_id' => $user->id,
            'assignment_id' => $assignment->id,
        ], now()->addMinutes(30));

        return response()->json([
            'success' => true,
            'form_session_token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone_number' => $user->phone_number,
            ],
        ]);
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        if (str_starts_with($digits, '09')) {
            return '98' . substr($digits, 1);
        }

        if (str_starts_with($digits, '+98')) {
            return substr($digits, 1);
        }

        return $digits;
    }

    public function show(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user('sanctum');
        $assignment = FormAssignment::findOrFail($assignmentId);

        $submission = $this->submissionService->getOrCreate($assignment, $user);
        $submission->load(['files', 'reviewer']);

        return response()->json([
            'assignment' => $assignment,
            'submission' => $submission,
        ]);
    }

    public function saveDraft(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user('sanctum');
        $assignment = FormAssignment::findOrFail($assignmentId);
        $submission = $this->submissionService->getOrCreate($assignment, $user);

        $validated = $request->validate([
            'form_data' => 'nullable|array',
            'checklist_responses' => 'nullable|array',
        ]);

        $submission = $this->submissionService->saveDraft($submission, $validated);

        return response()->json([
            'data' => $submission,
        ]);
    }

    public function submit(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user('sanctum');
        $assignment = FormAssignment::findOrFail($assignmentId);
        $submission = $this->submissionService->getOrCreate($assignment, $user);

        $validated = $request->validate([
            'form_data' => 'nullable|array',
            'checklist_responses' => 'nullable|array',
        ]);

        try {
            $submission = $this->submissionService->submit($submission, $validated);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Submission validation failed.',
                'errors' => $e->errors(),
            ], 422);
        }

        $token = $request->header('X-Form-Session');
        if ($token) {
            cache()->forget("form_session:{$token}");
        }

        return response()->json([
            'data' => $submission,
        ]);
    }

    public function uploadFile(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user('sanctum');
        $assignment = FormAssignment::findOrFail($assignmentId);
        $submission = $this->submissionService->getOrCreate($assignment, $user);

        $validated = $request->validate([
            'checklist_item_key' => 'required|string|max:255',
            'file' => 'required|file|max:10240',
        ]);

        $file = $this->submissionService->uploadFile(
            $submission,
            $validated['checklist_item_key'],
            $request->file('file'),
            $user
        );

        return response()->json([
            'data' => $file,
        ], 201);
    }

    public function deleteFile(Request $request, string $assignmentId, string $fileId): JsonResponse
    {
        $user = $request->user('sanctum');
        $assignment = FormAssignment::findOrFail($assignmentId);
        $submission = $this->submissionService->getOrCreate($assignment, $user);

        $file = $submission->files()->where('id', $fileId)->firstOrFail();
        $this->submissionService->removeFile($file);

        return response()->json([
            'message' => 'File removed.',
        ]);
    }

    public function linkRequest(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user('sanctum');
        $assignment = FormAssignment::findOrFail($assignmentId);
        $submission = $this->submissionService->getOrCreate($assignment, $user);

        if ($assignment->type !== FormAssignment::TYPE_PROCESSMAKER) {
            return response()->json([
                'message' => 'Only processmaker-type assignments can be linked to a request.',
            ], 422);
        }

        $validated = $request->validate([
            'pm4_request_id' => 'required|string|max:255',
            'pm4_task_id' => 'nullable|string|max:255',
            'pm4_process_id' => 'nullable|string|max:255',
        ]);

        $submission = $this->submissionService->linkRequest($submission, $validated);

        return response()->json([
            'data' => $submission,
        ]);
    }

    public function task(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user('sanctum');
        $assignment = FormAssignment::findOrFail($assignmentId);
        $submission = $this->submissionService->getOrCreate($assignment, $user);

        $result = $this->submissionService->resolveActiveTask($submission, $user);

        return response()->json([
            'data' => $result['task'],
            'tasks' => $result['tasks'],
            'success' => $result['success'],
            'error' => $result['error'] ?? null,
        ]);
    }

    public function documents(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user('sanctum');
        $assignment = FormAssignment::findOrFail($assignmentId);
        $submission = $this->submissionService->getOrCreate($assignment, $user);

        $documents = app(PersonnelDocumentService::class)->list($submission);

        return response()->json([
            'data' => $documents,
        ]);
    }

    public function uploadDocument(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user('sanctum');
        $assignment = FormAssignment::findOrFail($assignmentId);
        $submission = $this->submissionService->getOrCreate($assignment, $user);

        $validated = $request->validate([
            'category_key' => 'required|string|max:255',
            'subitem_key' => 'nullable|string|max:255',
            'file' => 'required|file|max:20480',
        ]);

        $document = app(PersonnelDocumentService::class)->upload(
            $submission,
            $user,
            $validated['category_key'],
            $validated['subitem_key'] ?? null,
            $request->file('file')
        );

        return response()->json([
            'data' => $document,
        ], 201);
    }

    public function deleteDocument(Request $request, string $assignmentId, string $documentId): JsonResponse
    {
        $user = $request->user('sanctum');
        $assignment = FormAssignment::findOrFail($assignmentId);
        $submission = $this->submissionService->getOrCreate($assignment, $user);

        $document = PersonnelDocument::query()
            ->where('submission_id', $submission->id)
            ->where('id', $documentId)
            ->firstOrFail();

        app(PersonnelDocumentService::class)->remove($document);

        return response()->json([
            'message' => 'Document removed.',
        ]);
    }
}
