<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\HR\Models\FormSubmission;
use App\Modules\HR\Models\PersonnelDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class PersonnelFileController extends Controller
{
    /**
     * Aggregate stats for HR admins: total documents, users covered,
     * category coverage and recent uploads.
     */
    public function stats(Request $request): JsonResponse
    {
        if (! $this->isAdmin($request->user())) {
            abort(403);
        }

        $categories = config('req2_categories.categories', []);
        $categoryKeys = array_column($categories, 'key');

        $documents = PersonnelDocument::query()
            ->whereNull('deleted_at')
            ->get(['category_key', 'user_id', 'created_at']);

        $coverage = collect($categoryKeys)
            ->mapWithKeys(function (string $key) use ($documents) {
                $count = $documents->where('category_key', $key)->count();

                return [$key => $count];
            })
            ->all();

        return response()->json([
            'data' => [
                'documents_total' => $documents->count(),
                'users_with_documents' => $documents->pluck('user_id')->unique()->count(),
                'categories_total' => count($categoryKeys),
                'categories_with_files' => collect($coverage)->filter(fn (int $n) => $n > 0)->count(),
                'recent_uploads' => $documents->where('created_at', '>=', now()->subDays(7))->count(),
                'coverage' => $coverage,
            ],
        ]);
    }

    /**
     * List personnel documents of a given user, grouped by Req2 category.
     * Admins can view any user; everyone else only their own file.
     */
    public function userDocuments(Request $request, int $userId): JsonResponse
    {
        $this->authorizeUserAccess($request->user(), $userId);

        return response()->json(
            $this->buildFile($userId, $this->isAdmin($request->user()))
        );
    }

    public function userDocumentDownload(Request $request, int $userId, string $documentId): StreamedResponse
    {
        $this->authorizeUserAccess($request->user(), $userId);

        return $this->download($documentId, $userId, $this->isAdmin($request->user()));
    }

    /**
     * The authenticated user's own personnel file.
     */
    public function myDocuments(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->getKey();

        return response()->json($this->buildFile($userId, false));
    }

    public function myDocumentDownload(Request $request, string $documentId): StreamedResponse
    {
        return $this->download($documentId, (int) $request->user()->getKey(), false);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildFile(int $userId, bool $includeHrOnly): array
    {
        $user = User::query()->findOrFail($userId);

        $documentsQuery = PersonnelDocument::query()
            ->where('user_id', $userId)
            ->with('submission:id,status,submitted_at');

        if (! $includeHrOnly) {
            $documentsQuery->where('is_hr_only', false);
        }

        $documents = $documentsQuery
            ->orderBy('category_key')
            ->orderBy('subitem_key')
            ->orderByDesc('version')
            ->get();

        $categories = collect(config('req2_categories.categories', []))
            ->map(function (array $category) use ($documents) {
                $categoryDocs = $documents
                    ->where('category_key', $category['key'])
                    ->map(fn (PersonnelDocument $doc) => $this->serializeDocument($doc))
                    ->values()
                    ->all();

                return [
                    'key' => $category['key'],
                    'label' => $category['label'] ?? $category['key'],
                    'required' => (bool) ($category['required'] ?? false),
                    'conditional' => (bool) ($category['conditional'] ?? false),
                    'documents' => $categoryDocs,
                    'has_file' => count($categoryDocs) > 0,
                ];
            })
            ->values();

        $required = $categories->where('required', true);

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone_number' => $user->phone_number,
            ],
            'categories' => $categories->all(),
            'summary' => [
                'documents_total' => $documents->count(),
                'categories_total' => $categories->count(),
                'categories_with_files' => $categories->where('has_file', true)->count(),
                'required_missing' => $required
                    ->where('has_file', false)
                    ->pluck('label')
                    ->values()
                    ->all(),
            ],
            'latest_submission' => $this->latestSubmission($userId),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function latestSubmission(int $userId): ?array
    {
        $submission = FormSubmission::query()
            ->where('user_id', $userId)
            ->orderByDesc('updated_at')
            ->first(['id', 'status', 'submitted_at', 'updated_at']);

        if (! $submission) {
            return null;
        }

        return [
            'id' => $submission->id,
            'status' => $submission->status,
            'submitted_at' => optional($submission->submitted_at)->toIso8601String(),
            'updated_at' => optional($submission->updated_at)->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeDocument(PersonnelDocument $document): array
    {
        return [
            'id' => $document->id,
            'category_key' => $document->category_key,
            'subitem_key' => $document->subitem_key,
            'original_filename' => $document->original_filename,
            'mime_type' => $document->mime_type,
            'file_size' => $document->file_size,
            'version' => $document->version,
            'is_hr_only' => $document->is_hr_only,
            'submission_id' => $document->submission_id,
            'created_at' => optional($document->created_at)->toIso8601String(),
        ];
    }

    protected function download(string $documentId, int $userId, bool $includeHrOnly): StreamedResponse
    {
        $query = PersonnelDocument::query()
            ->where('id', $documentId)
            ->where('user_id', $userId);

        if (! $includeHrOnly) {
            $query->where('is_hr_only', false);
        }

        $document = $query->firstOrFail();
        $disk = Storage::disk($document->storage_disk ?: 'personnel_documents');

        abort_unless($disk->exists($document->storage_path), 404, 'Document file not found.');

        return $disk->download($document->storage_path, $document->original_filename);
    }

    /**
     * Export all personnel documents of a user as a ZIP archive,
     * organized by Req2 category (and subitem) folders.
     * Admins can export any user; everyone else only their own file.
     */
    public function userDocumentsZip(Request $request, int $userId): StreamedResponse
    {
        $this->authorizeUserAccess($request->user(), $userId);

        return $this->exportZip($userId, $this->isAdmin($request->user()));
    }

    /**
     * The authenticated user's own personnel file as a ZIP archive.
     */
    public function myDocumentsZip(Request $request): StreamedResponse
    {
        return $this->exportZip((int) $request->user()->getKey(), false);
    }

    /**
     * Build and stream a ZIP archive of all personnel documents for a user.
     * Folder structure inside the ZIP:
     *   {category_key}/[{subitem_key}/]{original_filename}
     * Only non-soft-deleted documents are included; hr_only documents are
     * excluded unless the caller is an admin exporting someone else's file.
     */
    protected function exportZip(int $userId, bool $includeHrOnly): StreamedResponse
    {
        $user = User::query()->findOrFail($userId);

        $documents = PersonnelDocument::query()
            ->where('user_id', $userId)
            ->whereNull('deleted_at');

        if (! $includeHrOnly) {
            $documents->where('is_hr_only', false);
        }

        $documents = $documents
            ->orderBy('category_key')
            ->orderBy('subitem_key')
            ->orderByDesc('version')
            ->get();

        $fileName = 'personnel_file_user_'.$userId.'_'.now()->format('Ymd_His').'.zip';

        $response = new StreamedResponse(function () use ($documents): void {
            $zip = new ZipArchive;
            $tempPath = tempnam(sys_get_temp_dir(), 'zip_');

            if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                http_response_code(500);

                return;
            }

            foreach ($documents as $document) {
                $disk = Storage::disk($document->storage_disk ?: 'personnel_documents');

                if (! $disk->exists($document->storage_path)) {
                    continue;
                }

                $folder = $document->category_key;
                if ($document->subitem_key) {
                    $folder .= '/'.$document->subitem_key;
                }

                // Sanitize folder/file names for ZIP safety.
                $safeFolder = implode('/', array_map(fn (string $part) => $this->zipSafeName($part), explode('/', $folder)));
                $safeName = $this->zipSafeName($document->original_filename);
                $entryPath = $safeFolder.'/'.$safeName;

                $zip->addFromString($entryPath, $disk->get($document->storage_path));
            }

            $zip->close();

            readfile($tempPath);
            unlink($tempPath);
        });

        $response->headers->set('Content-Type', 'application/zip');
        $response->headers->set('Content-Disposition', 'attachment; filename="'.$fileName.'"');

        return $response;
    }

    protected function zipSafeName(string $name): string
    {
        return preg_replace('/[^a-zA-Z0-9._-]/', '_', $name);
    }

    protected function authorizeUserAccess(?User $actor, int $userId): void
    {
        if (! $actor) {
            abort(401);
        }

        if ((int) $actor->getKey() === $userId) {
            return;
        }

        if (! $this->isAdmin($actor)) {
            abort(403);
        }
    }

    protected function isAdmin(?User $user): bool
    {
        return (bool) ($user && method_exists($user, 'hasRole') && $user->hasRole('admin'));
    }
}
