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
use Illuminate\Support\Facades\Storage;

class MyFormsController extends Controller
{
    public function __construct(
        protected FormSubmissionService $submissionService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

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

    public function show(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user();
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
        $user = $request->user();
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
        $user = $request->user();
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

        return response()->json([
            'data' => $submission,
        ]);
    }

    public function uploadFile(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user();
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
        $user = $request->user();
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
        $user = $request->user();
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
        $user = $request->user();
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
        $user = $request->user();
        $assignment = FormAssignment::findOrFail($assignmentId);
        $submission = $this->submissionService->getOrCreate($assignment, $user);

        $documents = app(PersonnelDocumentService::class)->list($submission);

        return response()->json([
            'data' => $documents,
        ]);
    }

    public function uploadDocument(Request $request, string $assignmentId): JsonResponse
    {
        $user = $request->user();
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
        $user = $request->user();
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
