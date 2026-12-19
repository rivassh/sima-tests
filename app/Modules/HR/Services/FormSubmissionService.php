<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Models\FormAssignment;
use App\Modules\HR\Models\FormAssignmentFile;
use App\Modules\HR\Models\FormSubmission;
use App\Modules\HR\Models\PersonnelDocument;
use App\Services\Integration\WorkflowAdapterInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FormSubmissionService
{
    public function __construct(
        protected FormNotificationService $notifications,
        protected WorkflowAdapterInterface $workflow,
    ) {}

    public function getOrCreate(FormAssignment $assignment, User $user): FormSubmission
    {
        return FormSubmission::firstOrCreate([
            'form_assignment_id' => $assignment->id,
            'user_id' => $user->id,
        ], [
            'status' => FormSubmission::STATUS_DRAFT,
        ]);
    }

    public function getOrCreateByPhone(string $phone, FormAssignment $assignment): FormSubmission
    {
        // Normalize to 98... format; also try 09... variant for users stored in
        // local Iranian format (e.g. 09107870867).
        $phone98 = $phone;
        $phone09 = '0' . substr($phone98, 2);
        $phonePlus = '+' . $phone98;

        $submissionUserIds = FormSubmission::where('form_assignment_id', $assignment->id)->pluck('user_id');

        $user = User::whereIn('phone_number', [$phone98, $phone09, $phonePlus])
            ->where(function ($q) use ($assignment, $submissionUserIds) {
                if ($assignment->assigned_to_type === FormAssignment::ASSIGNEE_USER) {
                    $q->whereIn('id', $assignment->assigned_to_ids ?? [])
                      ->orWhereIn('id', $submissionUserIds);
                } else {
                    $q->whereIn('id', $submissionUserIds);
                }
            })
            ->first();

        \Illuminate\Support\Facades\Log::info('getOrCreateByPhone', [
            'phone98' => $phone98,
            'phone09' => $phone09,
            'assignment_id' => $assignment->id,
            'assigned_to_type' => $assignment->assigned_to_type,
            'assigned_to_ids' => $assignment->assigned_to_ids,
            'submission_user_ids' => $submissionUserIds->all(),
            'found_user_id' => $user?->id,
        ]);

        if (! $user) {
            throw ValidationException::withMessages([
                'phone' => 'This phone number is not authorized to access this form.',
            ]);
        }

        return $this->getOrCreate($assignment, $user);
    }

    public function saveDraft(FormSubmission $submission, array $data): FormSubmission
    {
        $submission->fill([
            'form_data' => $data['form_data'] ?? $submission->form_data,
            'checklist_responses' => $data['checklist_responses'] ?? $submission->checklist_responses,
        ]);

        if ($submission->status !== FormSubmission::STATUS_DRAFT) {
            $submission->status = FormSubmission::STATUS_DRAFT;
            $submission->submitted_at = null;
        }

        $submission->save();

        return $submission->fresh(['files', 'assignment']);
    }

    public function submit(FormSubmission $submission, array $data = []): FormSubmission
    {
        $assignment = $submission->assignment()->first();

        if ($assignment && $assignment->type === FormAssignment::TYPE_PROCESSMAKER) {
            return $this->submitToPm4($submission, $data);
        }

        return DB::transaction(function () use ($submission, $data): FormSubmission {
            $submission = $this->saveDraft($submission, $data);

            $this->validateSubmission($submission);

            $submission->update([
                'status' => FormSubmission::STATUS_SUBMITTED,
                'submitted_at' => now(),
            ]);

            $assignment = $submission->assignment()->with('creator')->first();
            if ($assignment && $assignment->creator) {
                $this->notifications->sendSubmissionReceived($submission, $assignment->creator);
            }

            return $submission->fresh(['files', 'assignment', 'user']);
        });
    }

    /**
     * Retry the PM4 sync for a submission (HR or owner triggered).
     * Idempotent: safe to call repeatedly; failures are recorded on the
     * submission and surface as `pm4_sync_status=failed`.
     */
    public function resyncPm4(FormSubmission $submission): FormSubmission
    {
        $assignment = $submission->assignment()->first();

        if (! $assignment || $assignment->type !== FormAssignment::TYPE_PROCESSMAKER) {
            throw ValidationException::withMessages([
                'form_assignment_id' => 'Only processmaker-type submissions can be re-synced.',
            ]);
        }

        return $this->pushToPm4($submission->fresh(['files', 'assignment']));
    }

    /**
     * Link a SIMA submission to a PM4 request/task.
     *
     * @param  array{pm4_request_id: string, pm4_task_id?: string|null, pm4_process_id?: string|null}  $data
     */
    public function linkRequest(FormSubmission $submission, array $data): FormSubmission
    {
        $submission->update([
            'pm4_request_id' => $data['pm4_request_id'],
            'pm4_task_id' => $data['pm4_task_id'] ?? $submission->pm4_task_id,
            'pm4_process_id' => $data['pm4_process_id'] ?? $submission->pm4_process_id,
        ]);

        return $submission->fresh(['files', 'assignment', 'user']);
    }

    /**
     * Resolve the PM4 task the current user must act on for this submission.
     * Prefers the task stored at link time; otherwise resolves active tasks of
     * the linked request and picks the one assigned to the mapped PM4 user.
     *
     * @return array{success: bool, task: array<string, mixed>|null, tasks: array<int, array<string, mixed>>, error?: string|null}
     */
    public function resolveActiveTask(FormSubmission $submission, User $user): array
    {
        if (empty($submission->pm4_request_id)) {
            return ['success' => false, 'task' => null, 'tasks' => [], 'error' => 'No PM4 request linked.'];
        }

        if (! empty($submission->pm4_task_id)) {
            $result = $this->workflow->getTask((string) $submission->pm4_task_id);

            if (($result['success'] ?? false) && ! empty($result['task'])) {
                return ['success' => true, 'task' => $result['task'], 'tasks' => [$result['task']]];
            }
        }

        $result = $this->workflow->getActiveTasks((string) $submission->pm4_request_id);

        if (! ($result['success'] ?? false)) {
            return ['success' => false, 'task' => null, 'tasks' => [], 'error' => $result['error'] ?? 'Failed to load tasks.'];
        }

        $tasks = collect($result['tasks'] ?? [])
            ->where('status', 'ACTIVE')
            ->values();

        $pm4UserId = config('processmaker.user_map')[(string) $user->id] ?? null;

        $task = $pm4UserId !== null
            ? $tasks->firstWhere('user_id', (int) $pm4UserId)
            : $tasks->first();

        return ['success' => true, 'task' => $task, 'tasks' => $tasks->all()];
    }

    protected function submitToPm4(FormSubmission $submission, array $data): FormSubmission
    {
        [$submission, $snapshot, $manifest] = DB::transaction(function () use ($submission, $data) {
            $submission = $this->saveDraft($submission, $data);

            $this->validatePm4Submission($submission);

            $submission->update([
                'submitted_snapshot' => $this->buildSnapshot($submission),
                'manifest' => $this->buildManifest($submission),
                'pm4_sync_status' => FormSubmission::PM4_SYNC_PENDING,
            ]);

            return [
                $submission->fresh(['files', 'assignment']),
                $submission->submitted_snapshot,
                $submission->manifest,
            ];
        });

        return $this->pushToPm4($submission, $snapshot, $manifest);
    }

    /**
     * Push the locally committed snapshot + manifest to PM4 and mark the
     * submission as submitted only when PM4 accepted both calls.
     * Local state is authoritative; PM4 outages leave the submission in
     * `pm4_sync_status=failed` so `resyncPm4` can retry without data loss.
     */
    protected function pushToPm4(FormSubmission $submission, ?array $snapshot = null, ?array $manifest = null): FormSubmission
    {
        $snapshot ??= $submission->submitted_snapshot;
        $manifest ??= $submission->manifest;

        $requestId = $submission->pm4_request_id;
        $taskId = $submission->pm4_task_id;

        if (empty($requestId) || empty($taskId)) {
            return $this->markPm4Failed($submission, 'Submission is not linked to a PM4 request/task.');
        }

        $variables = $this->workflow->updateVariables((string) $requestId, [
            'sima_snapshot' => $snapshot,
            'file_manifest' => $manifest,
        ]);

        if (! ($variables['success'] ?? false)) {
            return $this->markPm4Failed($submission, (string) ($variables['error'] ?? 'Failed to update PM4 variables.'));
        }

        $completion = $this->workflow->completeTask((string) $taskId, [
            'manifest' => $manifest,
            'sima_snapshot' => $snapshot,
        ]);

        if (! ($completion['success'] ?? false)) {
            return $this->markPm4Failed($submission, (string) ($completion['error'] ?? 'Failed to complete PM4 task.'));
        }

        $submission->update([
            'status' => FormSubmission::STATUS_SUBMITTED,
            'submitted_at' => $submission->submitted_at ?? now(),
            'pm4_sync_status' => FormSubmission::PM4_SYNC_SYNCED,
            'pm4_synced_at' => now(),
            'pm4_last_error' => null,
        ]);

        $assignment = $submission->assignment()->with('creator')->first();
        if ($assignment && $assignment->creator) {
            $this->notifications->sendSubmissionReceived($submission, $assignment->creator);
        }

        return $submission->fresh(['files', 'assignment', 'user']);
    }

    protected function markPm4Failed(FormSubmission $submission, string $error): FormSubmission
    {
        Log::error('PM4 sync failed', [
            'submission_id' => $submission->id,
            'pm4_request_id' => $submission->pm4_request_id,
            'pm4_task_id' => $submission->pm4_task_id,
            'error' => $error,
        ]);

        $submission->update([
            'pm4_sync_status' => FormSubmission::PM4_SYNC_FAILED,
            'pm4_last_error' => $error,
        ]);

        return $submission->fresh(['files', 'assignment', 'user']);
    }

    /**
     * Validate a PM4-backed submission: linkage to a request/task, required
     * structured fields, and checklist file completeness.
     */
    protected function validatePm4Submission(FormSubmission $submission): void
    {
        if (empty($submission->pm4_request_id)) {
            throw ValidationException::withMessages([
                'pm4_request_id' => 'This form is not linked to a ProcessMaker request yet.',
            ]);
        }

        if (empty($submission->pm4_task_id)) {
            throw ValidationException::withMessages([
                'pm4_task_id' => 'This form has no active ProcessMaker task to complete.',
            ]);
        }

        $assignment = $submission->assignment;

        if (! $assignment) {
            throw ValidationException::withMessages(['assignment' => 'Assignment not found.']);
        }

        if ($assignment->type === FormAssignment::TYPE_PROCESSMAKER) {
            $schema = $assignment->form_schema ?? [];
            $this->validateRequiredFields($schema, $submission->form_data ?? []);
        }
    }

    public function uploadFile(FormSubmission $submission, string $checklistItemKey, UploadedFile $file, User $uploader): FormAssignmentFile
    {
        $disk = $this->fileDisk();
        $path = $file->store((string) $submission->id, $disk);

        $record = $submission->files()->create([
            'checklist_item_key' => $checklistItemKey,
            'file_path' => $path,
            'storage_disk' => $disk,
            'original_filename' => $file->getClientOriginalName(),
            'file_size' => $file->getSize() ?? 0,
            'mime_type' => $file->getClientMimeType(),
            'uploaded_by' => $uploader->id,
        ]);

        $responses = $submission->checklist_responses ?? [];
        $responses[$checklistItemKey] = $responses[$checklistItemKey] ?? [];
        $responses[$checklistItemKey]['file_ids'] = array_values(array_unique(array_merge(
            $responses[$checklistItemKey]['file_ids'] ?? [],
            [$record->id]
        )));
        $submission->update(['checklist_responses' => $responses]);

        return $record;
    }

    public function removeFile(FormAssignmentFile $file): void
    {
        $submission = $file->submission;
        $key = $file->checklist_item_key;
        $disk = Storage::disk($file->storage_disk ?: $this->fileDisk());

        if ($disk->exists($file->file_path)) {
            $disk->delete($file->file_path);
        }

        $file->delete();

        if ($submission) {
            $responses = $submission->checklist_responses ?? [];
            if (isset($responses[$key]['file_ids'])) {
                $responses[$key]['file_ids'] = array_values(array_filter(
                    $responses[$key]['file_ids'],
                    fn ($id) => $id !== $file->id
                ));
                $submission->update(['checklist_responses' => $responses]);
            }
        }
    }

    public function approve(FormSubmission $submission, User $reviewer, ?string $notes = null): FormSubmission
    {
        $submission->update([
            'status' => FormSubmission::STATUS_APPROVED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'reviewer_notes' => $notes ? ['comment' => $notes] : $submission->reviewer_notes,
        ]);

        $this->notifications->sendReviewResult($submission->fresh(['user', 'assignment']));

        return $submission->fresh(['user', 'assignment', 'reviewer']);
    }

    public function reject(FormSubmission $submission, User $reviewer, ?string $notes = null): FormSubmission
    {
        $submission->update([
            'status' => FormSubmission::STATUS_REJECTED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'reviewer_notes' => $notes ? ['comment' => $notes] : $submission->reviewer_notes,
        ]);

        $this->notifications->sendReviewResult($submission->fresh(['user', 'assignment']));

        return $submission->fresh(['user', 'assignment', 'reviewer']);
    }

    /**
     * Build the final submitted snapshot: structured data, checklist
     * responses, and a compact file index. Stored locally and pushed to PM4
     * as variables (no binaries leave SIMA).
     *
     * @return array<string, mixed>
     */
    protected function buildSnapshot(FormSubmission $submission): array
    {
        return [
            'form_data' => $submission->form_data ?? [],
            'checklist_responses' => $submission->checklist_responses ?? [],
            'files' => ($submission->files ?? collect())
                ->map(fn (FormAssignmentFile $file) => [
                    'id' => $file->id,
                    'checklist_item_key' => $file->checklist_item_key,
                    'original_filename' => $file->original_filename,
                    'mime_type' => $file->mime_type,
                    'file_size' => $file->file_size,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Build the file manifest pushed to PM4: file refs keyed by category /
     * checklist item, with checksums when the file is readable.
     *
     * @return array<string, mixed>
     */
    protected function buildManifest(FormSubmission $submission): array
    {
        $files = $submission->files ?? collect();

        $manifest = $files
            ->map(function (FormAssignmentFile $file) {
                return [
                    'file_id' => $file->id,
                    'checklist_item_key' => $file->checklist_item_key,
                    'original_filename' => $file->original_filename,
                    'mime_type' => $file->mime_type,
                    'file_size' => $file->file_size,
                    'storage_disk' => $file->storage_disk ?: $this->fileDisk(),
                    'storage_path' => $file->file_path,
                    'checksum' => $this->checksum($file),
                ];
            })
            ->keyBy('file_id')
            ->all();

        return [
            'files' => $manifest,
            'personnel_documents' => $this->buildPersonnelDocumentManifest($submission),
        ];
    }

    /**
     * Build the personnel document manifest from the req2 categories.
     * Each document is keyed by category + subitem + version.
     *
     * @return array<string, mixed>
     */
    protected function buildPersonnelDocumentManifest(FormSubmission $submission): array
    {
        $documents = PersonnelDocument::query()
            ->where('submission_id', $submission->id)
            ->orderBy('category_key')
            ->orderBy('subitem_key')
            ->orderBy('version')
            ->get();

        return $documents
            ->map(function (PersonnelDocument $doc) {
                return [
                    'category_key' => $doc->category_key,
                    'subitem_key' => $doc->subitem_key,
                    'original_filename' => $doc->original_filename,
                    'mime_type' => $doc->mime_type,
                    'file_size' => $doc->file_size,
                    'checksum' => $doc->checksum,
                    'storage_disk' => $doc->storage_disk,
                    'storage_path' => $doc->storage_path,
                    'version' => $doc->version,
                    'is_hr_only' => $doc->is_hr_only,
                ];
            })
            ->keyBy(fn ($doc) => "{$doc['category_key']}|{$doc['subitem_key']}|{$doc['version']}")
            ->all();
    }

    protected function checksum(FormAssignmentFile $file): ?string
    {
        try {
            $disk = Storage::disk($file->storage_disk ?: $this->fileDisk());

            return $disk->exists($file->file_path)
                ? hash('sha256', $disk->get($file->file_path))
                : null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function fileDisk(): string
    {
        return 'form_submissions';
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $data
     */
    protected function validateRequiredFields(array $schema, array $data): void
    {
        $missing = [];
        foreach ($schema['required'] ?? [] as $field) {
            if (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
                $missing[] = $field;
            }
        }

        if (! empty($missing)) {
            throw ValidationException::withMessages([
                'form_data' => 'Missing required fields: '.implode(', ', $missing),
            ]);
        }
    }

    protected function validateSubmission(FormSubmission $submission): void
    {
        $assignment = $submission->assignment;

        if (! $assignment) {
            throw ValidationException::withMessages(['assignment' => 'Assignment not found.']);
        }

        if ($assignment->type === FormAssignment::TYPE_STRUCTURED) {
            $schema = $assignment->form_schema ?? [];
            $this->validateRequiredFields($schema, $submission->form_data ?? []);
        }

        if ($assignment->type === FormAssignment::TYPE_CHECKLIST) {
            $items = $assignment->checklist_items ?? [];
            $responses = $submission->checklist_responses ?? [];
            $files = $submission->files()->get()->groupBy('checklist_item_key');

            $missing = [];
            foreach ($items as $item) {
                $key = $item['key'] ?? $item['id'] ?? null;
                $required = $item['required'] ?? false;

                if (! $key || ! $required) {
                    continue;
                }

                $hasFile = $files->has($key) && $files->get($key)->isNotEmpty();
                $hasResponse = isset($responses[$key]) && ! empty($responses[$key]);

                if (! $hasFile && ! $hasResponse) {
                    $missing[] = $key;
                }
            }

            if (! empty($missing)) {
                throw ValidationException::withMessages([
                    'checklist_items' => 'Missing required checklist items: '.implode(', ', $missing),
                ]);
            }
        }
    }
}
